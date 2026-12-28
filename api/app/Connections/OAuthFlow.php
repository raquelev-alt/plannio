<?php

namespace App\Connections;

use App\Integrations\ConnectorRegistry;
use App\Integrations\Data\ExternalAccount;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\IntegrationSettings;
use App\Support\Audit;
use App\Support\TokenVault;
use App\Sync\Jobs\SyncAccountJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Autorización oficial en cuatro pasos: 1) ir a la red, 2) volver con un código, 3) elegir cuentas, 4) guardarlas.
 * Sirve igual para el equipo de la agencia (con sesión) y para el cliente que abre un enlace seguro (sin sesión).
 */
final class OAuthFlow
{
    public function __construct(private readonly ConnectorRegistry $registry, private readonly TokenVault $vault, private readonly IntegrationSettings $integrations) {}

    /**
     * Paso 1. $owner identifica a quien inicia: solo esa persona (o ese enlace) puede terminar.
     *
     * @param  list<string>  $platforms
     * @return array{demo:bool,state:string,authorization_url:?string}
     */
    public function start(string $tenantId, string $brandId, string $membershipId, string $owner, string $group, array $platforms): array
    {
        $first = $platforms[0];
        $scopes = array_values(array_unique(array_merge(...array_map(fn ($p) => array_keys(IntegrationSettings::PERMISSIONS[$p] ?? []), $platforms))));
        $state = Str::random(40);
        $url = $this->registry->for($first, $this->integrations->for($first))->authorizationUrl($state, $scopes);
        // «state» de un solo uso, 15 minutos: protege contra solicitudes falsificadas (CSRF).
        Cache::put("oauth_state:$state", ['tenant_id' => $tenantId, 'brand_id' => $brandId, 'group' => $group, 'platforms' => $platforms, 'membership_id' => $membershipId, 'owner' => $owner], now()->addMinutes(15));
        $demo = $this->registry->forcesFake();

        return ['demo' => $demo, 'state' => $state, 'authorization_url' => $demo ? null : $url];
    }

    /** @return array<string,mixed> contexto guardado al iniciar */
    public function claim(string $state, string $owner): array
    {
        $ctx = Cache::pull("oauth_state:$state");
        abort_if($ctx === null, 419, 'La autorización venció o ya se usó. Vuelve a iniciarla desde Conexiones.');
        abort_unless(hash_equals($ctx['owner'], $owner), 403, 'Esta autorización la inició otra persona.');

        return $ctx;
    }

    /**
     * Pasos 2 y 3: cambia el código por accesos y devuelve las cuentas para elegir. Los accesos quedan cifrados y nunca salen del servidor.
     *
     * @param  array<string,mixed>  $ctx
     * @return array<string,mixed>
     */
    public function exchange(array $ctx, string $code): array
    {
        $first = $ctx['platforms'][0];
        $tokens = $this->registry->for($first, $this->integrations->for($first))->exchangeCode($code);
        $accounts = [];
        $problems = [];
        foreach ($ctx['platforms'] as $p) {
            try {
                $found = $this->registry->for($p, $this->integrations->for($p))->listAccounts($tokens);
                if ($found === []) {
                    $problems[] = ['platform' => $p, 'message' => self::EMPTY[$p] ?? 'La red no devolvió cuentas para esta persona.'];
                }
                array_push($accounts, ...$found);
            } catch (\Throwable $e) {
                $problems[] = ['platform' => $p, 'message' => $e->getMessage()];
            }
        }
        $id = Str::random(40);
        Cache::put("oauth_pending:$id", Crypt::encryptString(serialize(['ctx' => $ctx, 'tokens' => $tokens, 'accounts' => $accounts])), now()->addMinutes(15));

        return ['pending' => $id, 'brand_id' => $ctx['brand_id'], 'group' => $ctx['group'], 'demo' => $this->registry->forcesFake(), 'problems' => $problems,
            'accounts' => array_map(function (ExternalAccount $a) use ($ctx, $tokens) {
                $used = $this->existing($ctx, $a);

                return ['key' => self::key($a), 'platform' => $a->platform, 'name' => $a->displayName, 'handle' => $a->handle, 'picture' => $a->picture, 'currency' => $a->currency,
                    'already' => $used !== null && $used->brand_id === $ctx['brand_id'], 'other_brand' => $used !== null && $used->brand_id !== $ctx['brand_id'] ? $used->brand_name : null,
                    'missing' => $this->registry->forcesFake() ? [] : IntegrationSettings::missing($a->platform, ($a->tokens ?? $tokens)->scopes)];
            }, $accounts)];
    }

    private const EMPTY = [
        'facebook' => 'No encontramos páginas de Facebook que administres. Comprueba que las seleccionaste al autorizar.',
        'instagram' => 'No encontramos una cuenta de Instagram profesional vinculada a tus páginas. Debe ser Empresa o Creador y estar vinculada a una página de Facebook.',
        'meta_ads' => 'No encontramos cuentas publicitarias a tu nombre.',
        'youtube' => 'Tu cuenta de Google no tiene un canal de YouTube.',
        'google_business' => 'Tu cuenta de Google no administra ninguna ficha de Business Profile.',
        'google_ads' => 'Tu cuenta de Google no tiene acceso a cuentas de Google Ads activas.',
        'linkedin' => 'No administras ninguna página de empresa en LinkedIn.',
    ];

    /**
     * Paso 4: guarda las cuentas elegidas.
     *
     * @param  list<string>  $keys
     * @return array{connected:int,brand_id:string,demo:bool}
     */
    public function save(string $pendingId, string $owner, array $keys, ?\Closure $authorize = null): array
    {
        $raw = Cache::get("oauth_pending:$pendingId");
        abort_if($raw === null, 419, 'La lista de cuentas venció. Vuelve a autorizar el acceso.');
        /** @var array{ctx:array<string,mixed>,tokens:OAuthTokens,accounts:list<ExternalAccount>} $p */
        $p = unserialize(Crypt::decryptString($raw), ['allowed_classes' => [OAuthTokens::class, ExternalAccount::class, \DateTimeImmutable::class]]);
        abort_unless(hash_equals($p['ctx']['owner'], $owner), 403, 'Esta autorización la inició otra persona.');
        if ($authorize !== null) {
            $authorize($p['ctx']);
        }
        $chosen = array_filter($p['accounts'], fn ($a) => in_array(self::key($a), $keys, true));
        abort_if($chosen === [], 422, 'Elige al menos una cuenta.');
        $saved = [];
        foreach ($chosen as $a) {
            $used = $this->existing($p['ctx'], $a);
            abort_if($used !== null && $used->brand_id !== $p['ctx']['brand_id'], 422, "«{$a->displayName}» ya está conectada a la marca ".($used->brand_name ?? '').'. Desconéctala allí primero.');
            $saved[] = $this->saveAccount($p['ctx'], $a, $a->tokens ?? $p['tokens'], $used !== null);
        }
        Cache::forget("oauth_pending:$pendingId");
        $demo = $this->registry->forcesFake();
        Audit::log('connection.connected', 'brand', $p['ctx']['brand_id'], null, ['group' => $p['ctx']['group'], 'accounts' => count($saved), 'demo' => $demo]);
        if (! $demo) {
            $tenant = $p['ctx']['tenant_id'];
            DB::afterCommit(fn () => array_map(fn ($id) => SyncAccountJob::dispatch($tenant, $id, true)->onQueue('sync'), $saved));
        }

        return ['connected' => count($saved), 'brand_id' => $p['ctx']['brand_id'], 'demo' => $demo];
    }

    private static function key(ExternalAccount $a): string
    {
        return $a->platform.':'.$a->externalId;
    }

    /** @param array<string,mixed> $ctx */
    private function externalId(array $ctx, ExternalAccount $a): string
    {
        // Solo en pruebas automáticas: dos marcas no comparten la misma cuenta simulada.
        return $a->externalId.($this->registry->forcesFake() ? '-'.substr($ctx['brand_id'], 0, 8) : '');
    }

    /** @param array<string,mixed> $ctx */
    private function existing(array $ctx, ExternalAccount $a): ?object
    {
        return DB::selectOne('SELECT sa.id, sa.brand_id, b.name AS brand_name FROM social_accounts sa JOIN brands b ON b.id = sa.brand_id
            WHERE sa.platform_code = ? AND sa.external_account_id = ? AND sa.deleted_at IS NULL', [$a->platform, $this->externalId($ctx, $a)]);
    }

    /** @param array<string,mixed> $ctx */
    private function saveAccount(array $ctx, ExternalAccount $a, OAuthTokens $tokens, bool $again): string
    {
        $external = $this->externalId($ctx, $a);
        $meta = json_encode($a->meta + ['picture' => $a->picture], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $id = DB::selectOne("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, provider_code, external_account_id, display_name, handle, status, connected_by, connected_at, meta)
            VALUES (?, ?, ?, 'direct', ?, ?, ?, 'connected', ?, now(), ?::jsonb)
            ON CONFLICT (tenant_id, platform_code, external_account_id) WHERE deleted_at IS NULL
            DO UPDATE SET status = 'connected', display_name = EXCLUDED.display_name, handle = EXCLUDED.handle, meta = EXCLUDED.meta, connected_at = now(), connected_by = EXCLUDED.connected_by,
              admin_action_required = false, admin_action_reason = NULL, admin_action_since = NULL, last_error = NULL
            RETURNING id", [$ctx['tenant_id'], $ctx['brand_id'], $a->platform, $external, $a->displayName, $a->handle, $ctx['membership_id'], $meta])->id;
        $this->vault->store($id, $ctx['tenant_id'], $tokens);
        DB::insert('INSERT INTO connection_events (tenant_id, social_account_id, event) VALUES (?, ?, ?)', [$ctx['tenant_id'], $id, $again ? 'reconnected' : 'connected']);
        if ($a->currency !== null) {
            DB::insert('INSERT INTO ad_accounts (tenant_id, brand_id, social_account_id, external_id, name, currency, timezone) VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING',
                [$ctx['tenant_id'], $ctx['brand_id'], $id, $external, $a->displayName, $a->currency, $a->meta['timezone'] ?? null]);
        }

        return $id;
    }
}
