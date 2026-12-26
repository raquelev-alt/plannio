<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Messaging\MailProvider;
use App\Support\Audit;
use App\Support\TokenVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * CON-01..03 · Conexiones por marca, enlace para el cliente y accesos por vencer.
 * Adaptación a API JSON del ConnectionController del kit (que dependía de vistas Blade no incluidas).
 * Todo pasa por PlatformConnector; con el conector de prueba la respuesta lo dice (demo = true).
 */
final class ConnectionController extends Controller
{
    private const GROUPS = [
        'meta' => ['facebook', 'instagram', 'meta_ads'],
        'google' => ['ga4', 'youtube', 'google_business', 'google_ads'],
        'tiktok' => ['tiktok'],
        'linkedin' => ['linkedin'],
    ];

    public function __construct(private readonly ConnectorRegistry $registry, private readonly TokenVault $vault) {}

    public function index(string $brand): JsonResponse
    {
        $this->needBrand('brands.view', $brand);
        $accounts = DB::select('SELECT sa.id, sa.platform_code, p.name AS platform_name, p.kind, sa.display_name, sa.handle, sa.status, sa.connected_at,
              sa.token_expires_at, sa.last_synced_at, sa.admin_action_required, sa.admin_action_reason
            FROM social_accounts sa JOIN platforms p ON p.code = sa.platform_code WHERE sa.brand_id = ? AND sa.deleted_at IS NULL ORDER BY p.kind, p.name', [$brand]);
        $groups = [];
        foreach (self::GROUPS as $g => $platforms) {
            $live = true;
            foreach ($platforms as $p) {
                $live = $live && $this->registry->isLive($p, $this->settings($p, false));
            }
            $groups[] = ['group' => $g, 'platforms' => $platforms, 'demo' => ! $live];
        }

        return response()->json(['accounts' => $accounts, 'groups' => $groups, 'can_manage' => $this->access()->canBrand('connections.manage', $brand, 'manage'),
            'formats' => DB::select('SELECT f.platform_code, f.format, f.name, p.text_limit, p.supports_publish FROM platform_formats f JOIN platforms p ON p.code = f.platform_code ORDER BY f.platform_code, f.name')]);
    }

    /** Paso 1: devuelve la dirección de autorización de la red (o del conector de prueba). */
    public function start(Request $request, string $brand, string $group): JsonResponse
    {
        $this->needBrand('connections.manage', $brand, 'manage');
        abort_unless(isset(self::GROUPS[$group]), 404, 'Grupo de redes desconocido.');
        $platforms = self::GROUPS[$group];
        $first = $platforms[0];
        $settings = $this->settings($first);
        $scopes = array_values(array_unique(array_merge(...array_map(fn ($p) => $this->settings($p, false)['scopes'] ?? [], $platforms))));
        $state = Str::random(40);
        // «state» de un solo uso, 15 minutos, ligado a la agencia, la marca y la persona que inició.
        Cache::put("oauth_state:$state", ['tenant_id' => $this->access()->tenantId, 'brand_id' => $brand, 'group' => $group, 'platforms' => $platforms,
            'membership_id' => $this->access()->membershipId, 'user_id' => $request->user()->id], now()->addMinutes(15));
        $demo = ! $this->registry->isLive($first, $settings);
        try {
            $url = $this->registry->for($first, $settings)->authorizationUrl($state, $scopes);
        } catch (NotConfiguredException $e) {
            return response()->json(['message' => 'Esta red está pendiente de configuración en Integraciones.', 'code' => 'not_configured'], 422);
        }

        return response()->json(['demo' => $demo, 'state' => $state, 'authorization_url' => $demo ? null : $url]);
    }

    /** Pasos 2 y 3: cambia el código por tokens, lista las cuentas y guarda las elegidas (o todas en modo prueba). */
    public function complete(Request $request): JsonResponse
    {
        $data = $request->validate(['state' => ['required', 'string', 'size:40'], 'code' => ['nullable', 'string', 'max:2000'], 'accounts' => ['sometimes', 'array'], 'accounts.*' => ['string', 'max:200']]);
        $ctx = Cache::pull('oauth_state:'.$data['state']);
        abort_if($ctx === null, 419, 'El enlace de autorización venció. Vuelve a intentarlo.');
        abort_unless($ctx['tenant_id'] === $this->access()->tenantId && $ctx['user_id'] === $request->user()->id, 403, 'Esta autorización no te pertenece.');
        $this->needBrand('connections.manage', $ctx['brand_id'], 'manage');

        $first = $ctx['platforms'][0];
        $settings = $this->settings($first);
        $demo = ! $this->registry->isLive($first, $settings);
        abort_if(! $demo && empty($data['code']), 422, 'Falta el código de autorización de la red.');
        $tokens = $this->registry->for($first, $settings)->exchangeCode((string) ($data['code'] ?? 'demo'));
        $saved = [];
        foreach ($ctx['platforms'] as $p) {
            foreach ($this->registry->for($p, $this->settings($p))->listAccounts($tokens) as $acc) {
                if (isset($data['accounts']) && ! in_array($acc->platform.':'.$acc->externalId, $data['accounts'], true)) {
                    continue;
                }
                $saved[] = $this->saveAccount($ctx, $acc, $tokens);
            }
        }
        Audit::log('connection.connected', 'brand', $ctx['brand_id'], null, ['group' => $ctx['group'], 'accounts' => count($saved), 'demo' => $demo]);

        return response()->json(['connected' => count($saved), 'demo' => $demo], 201);
    }

    /** @param array<string,mixed> $ctx */
    private function saveAccount(array $ctx, object $acc, OAuthTokens $tokens): string
    {
        // El identificador externo se liga a la marca: dos marcas en modo prueba no comparten la misma cuenta simulada.
        $external = $acc->externalId.(str_contains((string) $acc->externalId, '-demo-') ? '-'.substr($ctx['brand_id'], 0, 8) : '');
        $id = DB::selectOne("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, provider_code, external_account_id, display_name, handle, status, connected_by, connected_at, token_expires_at)
            VALUES (?, ?, ?, 'direct', ?, ?, ?, 'connected', ?, now(), ?)
            ON CONFLICT (tenant_id, platform_code, external_account_id) WHERE deleted_at IS NULL
            DO UPDATE SET status = 'connected', admin_action_required = false, admin_action_reason = NULL, admin_action_since = NULL,
              token_expires_at = EXCLUDED.token_expires_at, last_error = NULL
            RETURNING id", [$ctx['tenant_id'], $ctx['brand_id'], $acc->platform, $external, $acc->displayName, $acc->handle, $ctx['membership_id'], $tokens->expiresAt?->format(DATE_ATOM)])->id;
        $this->vault->store($id, $ctx['tenant_id'], $tokens);
        DB::insert("INSERT INTO connection_events (tenant_id, social_account_id, event) VALUES (?, ?, 'connected')", [$ctx['tenant_id'], $id]);
        if ($acc->currency !== null) {
            DB::insert('INSERT INTO ad_accounts (tenant_id, brand_id, social_account_id, external_id, name, currency) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING',
                [$ctx['tenant_id'], $ctx['brand_id'], $id, $external, $acc->displayName, $acc->currency]);
        }

        return $id;
    }

    public function disconnect(string $account): JsonResponse
    {
        $a = DB::selectOne('SELECT id, brand_id, display_name FROM social_accounts WHERE id = ? AND deleted_at IS NULL', [self::uuidOr404($account)]);
        abort_if($a === null, 404, 'No encontramos esta cuenta.');
        $this->needBrand('connections.manage', $a->brand_id, 'manage');
        abort_if(DB::selectOne("SELECT 1 AS x FROM content_variants WHERE social_account_id = ? AND status IN ('scheduled','retrying','publishing')", [$a->id]) !== null, 422, 'Hay publicaciones programadas en esta cuenta. Cancélalas o muévelas antes de desconectar.');
        // SEG-02: al desconectar se borran los tokens guardados.
        DB::delete('DELETE FROM account_credentials WHERE social_account_id = ?', [$a->id]);
        DB::update("UPDATE social_accounts SET status = 'revoked', deleted_at = now(), admin_action_required = false, admin_action_reason = NULL, admin_action_since = NULL WHERE id = ?", [$a->id]);
        DB::insert("INSERT INTO connection_events (tenant_id, social_account_id, event) VALUES (?, ?, 'revoked')", [$this->access()->tenantId, $a->id]);
        Audit::log('connection.revoked', 'social_account', $a->id, ['name' => $a->display_name]);

        return response()->json(['ok' => true]);
    }

    /** CON-02: enlace seguro para que el cliente conecte sus cuentas (vence en 7 días; solo se guarda su huella). */
    public function requestLink(Request $request, string $brand, MailProvider $mail): JsonResponse
    {
        $this->needBrand('connections.request', $brand, 'manage');
        $d = $request->validate(['email' => ['required', 'email:rfc'], 'platforms' => ['required', 'array', 'min:1'], 'platforms.*' => ['string', 'exists:platforms,code']], ['email.email' => 'Escribe un correo válido']);
        $token = Str::random(48);
        $row = DB::selectOne("INSERT INTO connection_requests (tenant_id, brand_id, platform_codes, sent_to_email, token_hash, requested_by, expires_at)
            VALUES (?,?,?::text[],?,?,?, now() + interval '7 days') RETURNING id, expires_at",
            [$this->access()->tenantId, $brand, '{'.implode(',', $d['platforms']).'}', $d['email'], hash('sha256', $token), $this->access()->membershipId]);
        $url = rtrim((string) config('plannio.urls.app'), '/').'/conectar/'.$token;
        $mail->send($d['email'], 'Conecta tus cuentas con '.app('tenant')->name, "Hola,\n\nTu agencia necesita que autorices el acceso a tus cuentas. Es un enlace seguro, sin compartir contraseñas (vence en 7 días):\n$url", $this->access()->tenantId);
        Audit::log('connection.link_sent', 'brand', $brand, null, ['platforms' => $d['platforms']]);

        return response()->json(['id' => $row->id, 'expires_at' => $row->expires_at] + (app()->environment('production') ? [] : ['link' => $url]), 201);
    }

    /** CON-03: bandeja de accesos por vencer (toda la agencia, según las marcas visibles). */
    public function expiring(): JsonResponse
    {
        $this->need('connections.request');
        [$where, $args] = $this->access()->brandFilter('sa.brand_id');

        return response()->json(['data' => DB::select("SELECT sa.id, sa.brand_id, b.name AS brand_name, sa.platform_code, p.name AS platform_name, sa.display_name, sa.status,
              sa.token_expires_at, sa.admin_action_reason, sa.admin_action_since
            FROM social_accounts sa JOIN brands b ON b.id = sa.brand_id JOIN platforms p ON p.code = sa.platform_code
            WHERE sa.deleted_at IS NULL AND sa.admin_action_required AND $where ORDER BY sa.token_expires_at NULLS FIRST", $args)]);
    }

    /** @return array<string,mixed> */
    private function settings(string $platform, bool $withSecrets = true): array
    {
        $s = (array) DB::selectOne('SELECT * FROM integration_settings WHERE platform_code = ?', [$platform]);
        $s['scopes'] = isset($s['scopes']) && is_string($s['scopes']) ? array_values(array_filter(explode(',', trim($s['scopes'], '{}')))) : ($s['scopes'] ?? []);

        return $withSecrets ? $s + $this->vault->integrationSecrets($platform) : $s;
    }
}
