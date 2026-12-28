<?php

namespace App\Http\Controllers\Agency;

use App\Connections\OAuthFlow;
use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Integrations\IntegrationSettings;
use App\Integrations\Platforms\TikTokConnector;
use App\Messaging\MailProvider;
use App\Publishing\Readiness;
use App\Support\Audit;
use App\Support\TenantContext;
use App\Support\TokenVault;
use App\Sync\Jobs\SyncAccountJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** CON-01..03 · Conexiones oficiales por marca, enlace para el cliente y accesos por vencer. */
final class ConnectionController extends Controller
{
    public function __construct(private readonly ConnectorRegistry $registry, private readonly TokenVault $vault, private readonly IntegrationSettings $integrations, private readonly OAuthFlow $flow) {}

    public function index(string $brand, Readiness $readiness): JsonResponse
    {
        $this->needBrand('brands.view', $brand);
        $accounts = DB::select("SELECT sa.id, sa.platform_code, p.name AS platform_name, p.kind, p.supports_publish, sa.display_name, sa.handle, sa.status, sa.connected_at, sa.meta->>'picture' AS picture,
              sa.token_expires_at, sa.last_synced_at, sa.last_error, sa.admin_action_required, sa.admin_action_reason, ac.scopes, (ac.refresh_token_enc IS NOT NULL) AS auto_renews
            FROM social_accounts sa JOIN platforms p ON p.code = sa.platform_code LEFT JOIN account_credentials ac ON ac.social_account_id = sa.id
            WHERE sa.brand_id = ? AND sa.deleted_at IS NULL ORDER BY p.kind DESC, p.name, sa.display_name", [$brand]);
        foreach ($accounts as $a) {
            $scopes = TokenVault::scopes($a->scopes);
            $a->is_sample = $a->scopes === null || $scopes === ['fake'];
            $a->missing = $a->is_sample ? [] : IntegrationSettings::missing($a->platform_code, $scopes);
            $a->permissions = $a->is_sample ? [] : array_values(array_filter(array_map(fn ($s) => IntegrationSettings::PERMISSIONS[$a->platform_code][$s][0] ?? null, $scopes)));
            $a->state = self::state($a);
            $a->publish_blocker = $a->supports_publish ? $readiness->blocker($a->id) : null;
            unset($a->scopes);
        }
        $names = array_column(DB::select('SELECT code, name FROM platforms'), 'name', 'code');
        $networks = [];
        foreach (IntegrationSettings::GROUPS as $g => $platforms) {
            foreach ($platforms as $p) {
                $s = $this->integrations->for($p);
                $networks[] = ['platform' => $p, 'name' => $names[$p] ?? $p, 'group' => $g, 'configured' => $this->registry->isLive($p, $s) && ($s['is_enabled'] ?? true),
                    'permissions' => array_values(array_map(fn ($d) => ['label' => $d[0], 'kind' => $d[1]], IntegrationSettings::PERMISSIONS[$p]))];
            }
        }

        return response()->json(['accounts' => $accounts, 'networks' => $networks, 'demo' => $this->registry->forcesFake(),
            'can_manage' => $this->access()->canBrand('connections.manage', $brand, 'manage'), 'can_request' => $this->access()->canBrand('connections.request', $brand, 'manage'),
            'formats' => DB::select('SELECT f.platform_code, f.format, f.name, p.text_limit, p.supports_publish FROM platform_formats f JOIN platforms p ON p.code = f.platform_code ORDER BY f.platform_code, f.name')]);
    }

    /** Estado que ve la persona, a partir de lo que de verdad hay guardado. */
    private static function state(object $a): string
    {
        return match (true) {
            $a->is_sample => 'disconnected',
            in_array($a->status, ['expired', 'revoked'], true) => 'reconnect',
            $a->status === 'error' => 'error',
            array_filter($a->missing, fn ($m) => $m['kind'] === 'publish') !== [] || $a->admin_action_reason === 'platform_restriction' => 'missing_permissions',
            $a->status === 'expiring' => 'expiring',
            $a->status === 'connected' => 'connected',
            default => 'disconnected',
        };
    }

    private function owner(Request $request): string
    {
        return 'user:'.$request->user()->id.':'.$this->access()->tenantId;
    }

    /** Paso 1: devuelve la dirección oficial de autorización de la red. */
    public function start(Request $request, string $brand, string $group): JsonResponse
    {
        $this->needBrand('connections.manage', $brand, 'manage');
        abort_unless(isset(IntegrationSettings::GROUPS[$group]), 404, 'Grupo de redes desconocido.');
        $d = $request->validate(['platforms' => ['sometimes', 'array', 'min:1'], 'platforms.*' => ['string', 'in:'.implode(',', IntegrationSettings::GROUPS[$group])]], ['platforms.*.in' => 'Esa red no pertenece a este proveedor.']);

        try {
            return response()->json($this->flow->start($this->access()->tenantId, $brand, $this->access()->membershipId, $this->owner($request), $group, array_values($d['platforms'] ?? IntegrationSettings::GROUPS[$group])));
        } catch (NotConfiguredException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'not_configured'], 422);
        }
    }

    /** Pasos 2 y 3: valida «state», cambia el código por accesos y devuelve las cuentas para elegir. */
    public function complete(Request $request): JsonResponse
    {
        $d = $request->validate(['state' => ['required', 'string', 'size:40'], 'code' => ['nullable', 'string', 'max:4000']], ['state.*' => 'Este intento de conexión no es válido o ya venció. Vuelve a empezar desde Plannio.', 'code.*' => 'La red no entregó la autorización. Vuelve a intentarlo.']);
        $ctx = $this->flow->claim($d['state'], $this->owner($request));
        $this->needBrand('connections.manage', $ctx['brand_id'], 'manage');
        abort_if(! $this->registry->forcesFake() && empty($d['code']), 422, 'La red no devolvió el código de autorización.');

        try {
            return response()->json($this->flow->exchange($ctx, (string) ($d['code'] ?? 'prueba')));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'authorization_failed'], 422);
        }
    }

    /** Paso 4: guarda las cuentas elegidas. */
    public function select(Request $request): JsonResponse
    {
        $d = $request->validate(['pending' => ['required', 'string', 'size:40'], 'accounts' => ['required', 'array', 'min:1', 'max:100'], 'accounts.*' => ['string', 'max:300']], ['accounts.required' => 'Elige al menos una cuenta.', 'accounts.min' => 'Elige al menos una cuenta.']);

        return response()->json($this->flow->save($d['pending'], $this->owner($request), $d['accounts'], fn ($ctx) => $this->needBrand('connections.manage', $ctx['brand_id'], 'manage')), 201);
    }

    /** Pide ahora las métricas y publicaciones de la cuenta. */
    public function sync(string $account): JsonResponse
    {
        $a = $this->account($account);
        $this->needBrand('connections.manage', $a->brand_id, 'manage');
        $scopes = TokenVault::scopes(DB::selectOne('SELECT scopes FROM account_credentials WHERE social_account_id = ?', [$a->id])?->scopes);
        abort_if($scopes === [] || $scopes === ['fake'], 422, 'Es una cuenta de ejemplo: no hay nada que sincronizar. Conecta la cuenta real.');
        $tenant = $this->access()->tenantId;
        TenantContext::afterCommitting(fn () => SyncAccountJob::dispatch($tenant, $a->id)->onQueue('sync'));

        return response()->json(['ok' => true, 'message' => 'Estamos pidiendo los datos a la red. Pueden tardar unos minutos.']);
    }

    /** TikTok exige mostrar a nombre de quién se publica y qué privacidad permite hoy. */
    public function creatorInfo(string $account): JsonResponse
    {
        $a = $this->account($account);
        $this->needBrand('content.create', $a->brand_id, 'collaborate');
        abort_unless($a->platform_code === 'tiktok', 404, 'Solo aplica a TikTok.');
        $c = $this->registry->for('tiktok', $this->integrations->for('tiktok'));
        if (! $c instanceof TikTokConnector) {
            return response()->json(['data' => null]);
        }
        try {
            return response()->json(['data' => $c->creatorInfo($this->vault->freshTokens($a->id, $this->access()->tenantId, $c))]);
        } catch (\RuntimeException $e) {
            return response()->json(['data' => null, 'message' => $e->getMessage()]);
        }
    }

    private function account(string $id): object
    {
        $a = DB::selectOne('SELECT id, brand_id, platform_code, display_name FROM social_accounts WHERE id = ? AND deleted_at IS NULL', [self::uuidOr404($id)]);
        abort_if($a === null, 404, 'No encontramos esta cuenta.');

        return $a;
    }

    public function disconnect(string $account): JsonResponse
    {
        $a = $this->account($account);
        $this->needBrand('connections.manage', $a->brand_id, 'manage');
        abort_if(DB::selectOne("SELECT 1 AS x FROM content_variants WHERE social_account_id = ? AND status IN ('scheduled','retrying','publishing')", [$a->id]) !== null, 422, 'Hay publicaciones programadas en esta cuenta. Cancélalas o muévelas antes de desconectar.');
        $this->revokeAtNetwork($a);
        // SEG-02: al desconectar se borran los tokens guardados.
        DB::delete('DELETE FROM account_credentials WHERE social_account_id = ?', [$a->id]);
        DB::update("UPDATE social_accounts SET status = 'revoked', deleted_at = now(), admin_action_required = false, admin_action_reason = NULL, admin_action_since = NULL WHERE id = ?", [$a->id]);
        DB::insert("INSERT INTO connection_events (tenant_id, social_account_id, event) VALUES (?, ?, 'revoked')", [$this->access()->tenantId, $a->id]);
        Audit::log('connection.revoked', 'social_account', $a->id, ['name' => $a->display_name]);

        return response()->json(['ok' => true]);
    }

    /** Retira también el permiso en la red, salvo que otras cuentas de la agencia usen la misma autorización. */
    private function revokeAtNetwork(object $a): void
    {
        $group = IntegrationSettings::GROUPS[IntegrationSettings::groupOf($a->platform_code) ?? ''] ?? [];
        $others = $group === [] ? null : DB::selectOne('SELECT 1 AS x FROM social_accounts sa JOIN account_credentials ac ON ac.social_account_id = sa.id WHERE sa.id <> ? AND sa.deleted_at IS NULL AND sa.platform_code IN ('.implode(',', array_fill(0, count($group), '?')).') LIMIT 1', [$a->id, ...$group]);
        if ($group === [] || $others !== null) {
            return;
        }
        try {
            $tokens = $this->vault->tokensFor($a->id);
            if ($tokens->scopes !== ['fake']) {
                $this->registry->for($a->platform_code, $this->integrations->for($a->platform_code))->revoke($tokens);
            }
        } catch (\Throwable) {
            // La desconexión en Plannio se completa aunque la red no conteste.
        }
    }

    /** CON-02: enlace seguro para que el cliente conecte sus cuentas (vence en 7 días; solo se guarda su huella). */
    public function requestLink(Request $request, string $brand, MailProvider $mail): JsonResponse
    {
        $this->needBrand('connections.request', $brand, 'manage');
        $d = $request->validate(['email' => ['required', 'email:rfc'], 'platforms' => ['required', 'array', 'min:1'], 'platforms.*' => ['string', 'in:'.implode(',', array_merge(...array_values(IntegrationSettings::GROUPS)))]], ['email.email' => 'Escribe un correo válido', 'platforms.*.in' => 'Esa red no se conecta por enlace.']);
        $token = Str::random(48);
        $row = DB::selectOne("INSERT INTO connection_requests (tenant_id, brand_id, platform_codes, sent_to_email, token_hash, requested_by, expires_at)
            VALUES (?,?,?::text[],?,?,?, now() + interval '7 days') RETURNING id, expires_at",
            [$this->access()->tenantId, $brand, '{'.implode(',', $d['platforms']).'}', $d['email'], hash('sha256', $token), $this->access()->membershipId]);
        $url = rtrim((string) config('plannio.urls.app'), '/').'/conectar/'.$token;
        $mail->send($d['email'], 'Conecta tus cuentas con '.app('tenant')->name, "Hola,\n\nTu agencia necesita que autorices el acceso a tus cuentas. Es un enlace seguro, sin compartir contraseñas (vence en 7 días):\n$url", $this->access()->tenantId);
        Audit::log('connection.link_sent', 'brand', $brand, null, ['platforms' => $d['platforms']]);

        return response()->json(['id' => $row->id, 'expires_at' => $row->expires_at, 'link' => $url], 201);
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
}
