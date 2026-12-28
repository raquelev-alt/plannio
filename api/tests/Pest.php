<?php

use App\Integrations\Data\OAuthTokens;
use App\Models\User;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

const ROLES = ['owner', 'admin', 'analyst', 'designer', 'client_viewer', 'client_approver'];

/**
 * Crea una agencia aislada con una persona por cada uno de los seis roles, dos marcas y una cuenta conectada por marca.
 * Analista y diseñador acceden a las dos marcas; los dos clientes, solo a la primera.
 *
 * @return array{tenant:string, users:array<string,User>, memberships:array<string,string>, brands:list<string>, accounts:list<string>}
 */
function agency(string $plan = 'agencia'): array
{
    $db = DB::connection('platform');
    $slug = 'prueba-'.Str::lower(Str::random(10));
    $tenant = $db->selectOne("INSERT INTO tenants (name, slug, status) VALUES (?, ?, 'active') RETURNING id", ['Agencia '.$slug, $slug])->id;
    $db->insert("INSERT INTO subscriptions (tenant_id, plan_code, status, period_start, period_end) VALUES (?, ?, 'active', current_date, current_date + 30)", [$tenant, $plan]);

    $out = $db->transaction(function () use ($db, $tenant, $slug) {
        $db->statement('SELECT seed_tenant_defaults(?)', [$tenant]);
        $db->statement("SELECT set_config('app.tenant_id', ?, true)", [$tenant]);
        $db->insert('INSERT INTO tenant_branding (tenant_id, display_name) VALUES (?, ?)', [$tenant, 'Agencia '.$slug]);
        $brands = [];
        $accounts = [];
        foreach (['uno', 'dos'] as $b) {
            $id = $db->selectOne('INSERT INTO brands (tenant_id, name, slug) VALUES (?, ?, ?) RETURNING id', [$tenant, "Marca $b", "marca-$b"])->id;
            $brands[] = $id;
            $accounts[] = $db->selectOne("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, status, connected_at, token_expires_at)
                VALUES (?, ?, 'instagram', ?, ?, 'connected', now(), now() + interval '50 days') RETURNING id", [$tenant, $id, "ig-$slug-$b", "Instagram $b"])->id;
        }
        $users = [];
        $memberships = [];
        foreach (ROLES as $role) {
            $uid = $db->selectOne('INSERT INTO users (email, name, password_hash, email_verified_at) VALUES (?, ?, ?, now()) RETURNING id', ["$role@$slug.test", "Persona $role", Hash::make('Clave-de-prueba-1')])->id;
            $mid = $db->selectOne("INSERT INTO memberships (tenant_id, user_id, role_id, status, joined_at) SELECT ?, ?, id, 'active', now() FROM roles WHERE tenant_id = ? AND code = ? RETURNING id", [$tenant, $uid, $tenant, $role])->id;
            $access = ['analyst' => 'manage', 'designer' => 'publish', 'client_viewer' => 'view', 'client_approver' => 'approve'][$role] ?? null;
            if ($access !== null) {
                foreach (in_array($role, ['analyst', 'designer'], true) ? $brands : [$brands[0]] as $bid) {
                    $db->insert('INSERT INTO brand_members (tenant_id, brand_id, membership_id, access) VALUES (?,?,?,?)', [$tenant, $bid, $mid, $access]);
                }
            }
            $users[$role] = $uid;
            $memberships[$role] = $mid;
        }

        return ['tenant' => $tenant, 'users' => $users, 'memberships' => $memberships, 'brands' => $brands, 'accounts' => $accounts];
    });
    $out['users'] = array_map(fn ($id) => User::query()->findOrFail($id), $out['users']);

    return $out;
}

/** Persona autenticada con su agencia elegida (como tras ingresar). */
function as_(array $agency, string $role): TestCase
{
    // Cada persona tiene su propia sesión: se limpia la anterior antes de cambiar de usuario.
    app('auth')->forgetGuards();
    test()->flushSession();

    return test()->actingAs($agency['users'][$role])->withSession(['tenant_id' => $agency['tenant']]);
}

function demoUser(string $email): User
{
    return User::query()->where('email', $email)->firstOrFail();
}

function staff(string $role): TestCase
{
    app('auth')->forgetGuards();
    test()->flushSession();

    return test()->actingAs(demoUser((['super' => 'superadmin'][$role] ?? $role).'@demo.plannio.test'));
}

/** Publicación en borrador con una variante de Instagram en la marca indicada. */
function draft(array $agency, int $brand = 0, string $as = 'designer', array $extra = []): string
{
    return as_($agency, $as)->postJson('/api/content', $extra + [
        'media_asset_ids' => $extra['media_asset_ids'] ?? [photo($agency, $brand)], 'brand_id' => $agency['brands'][$brand], 'title' => 'Publicación de prueba', 'base_text' => 'Texto de prueba',
        'variants' => [['social_account_id' => $agency['accounts'][$brand], 'format' => 'feed', 'scheduled_at' => now()->addDays(2)->toIso8601String()]],
    ])->assertCreated()->json('id');
}

/** Foto ya guardada en la biblioteca de la marca (Instagram no publica sin archivo). */
function photo(array $a, int $brand = 0, string $kind = 'image', ?float $seconds = null): string
{
    $mime = $kind === 'image' ? 'image/png' : 'video/mp4';
    $file = row("INSERT INTO files (tenant_id, disk, path, original_name, mime_type, size_bytes, source) VALUES (?, 'local', ?, 'archivo', ?, 1000, 'upload') RETURNING id", [$a['tenant'], 'prueba/'.Str::random(12), $mime])->id;

    return row("INSERT INTO media_assets (tenant_id, brand_id, file_id, source, name, kind, width, height, duration_seconds) VALUES (?, ?, ?, 'upload', 'Archivo', ?, 1080, 1080, ?) RETURNING id", [$a['tenant'], $a['brands'][$brand], $file, $kind, $seconds])->id;
}

/** Métricas diarias de 60 días en la cuenta de la marca. */
function metrics(array $a, int $brand = 0): void
{
    row("INSERT INTO account_metrics_daily (tenant_id, social_account_id, metric_on, metric_code, value)
        SELECT ?, ?, current_date - d, m, 100 + d FROM generate_series(1, 60) d, unnest(ARRAY['ig.reach','ig.interactions','ig.followers']) m RETURNING value", [$a['tenant'], $a['accounts'][$brand]]);
}

/** Conectores oficiales con credenciales de aplicación inventadas. Las respuestas de la red las define cada prueba con Http::fake: comprueban el contrato, no una integración real. */
function live(): void
{
    config(['plannio.urls.media' => 'https://plannio-prueba.example', 'plannio.platforms.meta.client_id' => 'app-1', 'plannio.platforms.meta.client_secret' => 'secreto-meta', 'plannio.platforms.google.client_id' => 'g-1', 'plannio.platforms.google.client_secret' => 'secreto-google',
        'plannio.platforms.tiktok.client_id' => 't-1', 'plannio.platforms.tiktok.client_secret' => 'secreto-tiktok', 'plannio.platforms.linkedin.client_id' => 'l-1', 'plannio.platforms.linkedin.client_secret' => 'secreto-linkedin']);
    app()->instance(App\Integrations\ConnectorRegistry::class, new App\Integrations\ConnectorRegistry(false));
    Illuminate\Support\Facades\Http::preventStrayRequests();
}

/** Accesos con todos los permisos de la red, como los que deja una autorización completa. */
function authorize_account(array $a, string $account, string $platform, ?array $scopes = null): void
{
    TenantContext::run($a['tenant'], fn () => app(TokenVault::class)->store($account, $a['tenant'],
        new OAuthTokens('token-de-la-red', null, new DateTimeImmutable('+50 days'), $scopes ?? array_keys(App\Integrations\IntegrationSettings::PERMISSIONS[$platform]))));
}

/** Contraseña demo del entorno de pruebas (phpunit.xml). Nunca la de la demostración real. */
function demoPassword(): string
{
    return (string) config('plannio.demo.password');
}

/** Guarda credenciales de prueba para que las cuentas de la agencia puedan publicar con el conector de prueba. */
function withTokens(array $a): void
{
    TenantContext::run($a['tenant'], function () use ($a) {
        foreach ($a['accounts'] as $id) {
            app(TokenVault::class)->store($id, $a['tenant'], new OAuthTokens('fake-access-prueba', 'fake-refresh', new DateTimeImmutable('+30 days'), ['fake']));
        }
    });
}

/** Consulta directa para comprobar lo que quedó guardado (conexión de plataforma, sin pasar por la API). */
function row(string $sql, array $args = []): ?object
{
    return DB::connection('platform')->selectOne($sql, $args);
}
