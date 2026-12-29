<?php

use App\Integrations\ConnectorRegistry;
use App\Publishing\Jobs\ConfirmPublicationJob;
use App\Publishing\Jobs\PublishVariantJob;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

/*
 | Contrato con las APIs oficiales: las respuestas de cada red están escritas aquí según su documentación.
 | Comprueban que Plannio pide y entiende lo correcto. NO son una verificación contra las redes reales.
 */

function meta_ok(array $extra = []): void
{
    Http::fake($extra + [
        'graph.facebook.com/v26.0/oauth/access_token' => Http::sequence()->push(['access_token' => 'corto', 'expires_in' => 3600])->push(['access_token' => 'largo-persona', 'expires_in' => 5184000]),
        'graph.facebook.com/v26.0/me/permissions' => Http::response(['data' => [['permission' => 'pages_show_list', 'status' => 'granted'], ['permission' => 'instagram_basic', 'status' => 'granted'],
            ['permission' => 'instagram_manage_insights', 'status' => 'granted'], ['permission' => 'instagram_manage_comments', 'status' => 'granted'], ['permission' => 'instagram_content_publish', 'status' => 'declined'], ['permission' => 'pages_manage_posts', 'status' => 'granted'],
            ['permission' => 'pages_read_engagement', 'status' => 'granted'], ['permission' => 'read_insights', 'status' => 'granted']]]),
        'graph.facebook.com/v26.0/me/accounts*' => Http::response(['data' => [
            ['id' => '111', 'name' => 'Café Uno', 'access_token' => 'pagina-111', 'tasks' => ['CREATE_CONTENT'], 'instagram_business_account' => ['id' => '999', 'username' => 'cafeuno', 'name' => 'Café Uno']],
            ['id' => '222', 'name' => 'Otra página', 'access_token' => 'pagina-222', 'tasks' => ['CREATE_CONTENT']]]]),
        'graph.facebook.com/*' => Http::response(['data' => []]),
    ]);
}

it('CON-01 conexión oficial: dirección de la red, state, código, elección de cuentas y permisos guardados', function () {
    live();
    meta_ok();
    $a = agency();
    $b = $a['brands'][0];
    $s = as_($a, 'admin')->postJson("/api/brands/$b/connections/meta/start", ['platforms' => ['facebook', 'instagram']])->assertOk()->assertJsonPath('demo', false);
    $url = $s->json('authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($url)->toStartWith('https://www.facebook.com/v26.0/dialog/oauth?')->and($q['client_id'])->toBe('app-1')->and($q['state'])->toBe($s->json('state'))->and($q['scope'])->toContain('instagram_content_publish')
        ->and($q['redirect_uri'])->toEndWith('/conexiones/callback/meta')->and($url)->not->toContain('secreto-meta');

    as_($a, 'admin')->postJson('/api/connections/complete', ['state' => str_repeat('x', 40), 'code' => 'abc'])->assertStatus(419);      // state inventado
    $s2 = as_($a, 'admin')->postJson("/api/brands/$b/connections/meta/start")->json('state');
    as_($a, 'admin')->postJson('/api/connections/complete', ['state' => $s2])->assertStatus(422);                                        // la red no devolvió código

    $r = as_($a, 'admin')->postJson('/api/connections/complete', ['state' => $s->json('state'), 'code' => 'codigo'])->assertOk();
    expect($r->json('accounts'))->toHaveCount(3)->and($r->getContent())->not->toContain('largo-persona')->not->toContain('pagina-111');
    $ig = collect($r->json('accounts'))->firstWhere('platform', 'instagram');
    expect(array_column($ig['missing'], 'scope'))->toBe(['instagram_content_publish']);

    // Elige una página y el Instagram: la otra página no se guarda.
    as_($a, 'admin')->postJson('/api/connections/select', ['pending' => $r->json('pending'), 'accounts' => ['facebook:111', 'instagram:999']])->assertCreated()->assertJsonPath('connected', 2);
    $list = as_($a, 'admin')->getJson("/api/brands/$b/connections")->assertOk();
    $by = collect($list->json('accounts'))->keyBy('display_name');
    expect($by->has('Otra página'))->toBeFalse()->and($list->getContent())->not->toContain('pagina-111');
    $fb = collect($list->json('accounts'))->first(fn ($x) => $x['platform_code'] === 'facebook');
    $ig = collect($list->json('accounts'))->first(fn ($x) => $x['platform_code'] === 'instagram' && ! $x['is_sample']);
    expect($fb['state'])->toBe('connected')->and($fb['permissions'])->toContain('Crear publicaciones en tu página')->and($fb['token_expires_at'])->not->toBeNull()->and($fb['publish_blocker'])->toBeNull()
        ->and($ig['state'])->toBe('missing_permissions')->and($ig['publish_blocker']['code'])->toBe('missing_permission');
    // Los accesos se guardan cifrados y cada página usa el suyo.
    expect(row("SELECT encode(access_token_enc, 'escape') AS t FROM account_credentials WHERE social_account_id = ?", [$fb['id']])->t)->not->toContain('pagina-111');
    TenantContext::run($a['tenant'], fn () => expect(app(TokenVault::class)->tokensFor($fb['id'])->accessToken)->toBe('pagina-111'));
    // La cuenta de ejemplo creada sin autorización nunca aparece como conectada.
    expect(collect($list->json('accounts'))->firstWhere('id', $a['accounts'][0])['state'])->toBe('disconnected');
});

it('CON-01 sin las credenciales de la aplicación dice qué falta y no simula la conexión', function () {
    app()->instance(ConnectorRegistry::class, new ConnectorRegistry(false));
    config(['plannio.platforms.meta.client_id' => null, 'plannio.platforms.meta.client_secret' => null]);
    $a = agency();
    as_($a, 'admin')->postJson("/api/brands/{$a['brands'][0]}/connections/meta/start")->assertStatus(422)->assertJsonPath('code', 'not_configured')
        ->assertJsonPath('message', 'Falta el ID de la aplicación de Facebook. Quien administra debe cargarlo en la Consola, en Integraciones.');
    $n = collect(as_($a, 'admin')->getJson("/api/brands/{$a['brands'][0]}/connections")->json('networks'));
    expect($n->firstWhere('platform', 'facebook')['configured'])->toBeFalse();
    $id = draft($a);
    $r = as_($a, 'designer')->postJson("/api/content/$id/publish-now")->assertStatus(422);
    expect($r->json('message'))->toContain('Falta registrar la aplicación de Instagram');
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('status', 'draft');
});

it('CON-01 un error de la red al autorizar se muestra y no deja nada guardado', function () {
    live();
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'This authorization code has expired.', 'code' => 100]], 400)]);
    $a = agency();
    $s = as_($a, 'admin')->postJson("/api/brands/{$a['brands'][0]}/connections/meta/start")->json('state');
    $r = as_($a, 'admin')->postJson('/api/connections/complete', ['state' => $s, 'code' => 'viejo'])->assertStatus(422)->assertJsonPath('code', 'authorization_failed');
    expect($r->json('message'))->toContain('expired')->not->toContain('secreto-meta');
    expect(row('SELECT 1 AS x FROM account_credentials WHERE tenant_id = ?', [$a['tenant']]))->toBeNull();
});

it('CON-02 el cliente conecta desde un enlace seguro, solo las redes pedidas y solo mientras no venza', function () {
    live();
    meta_ok();
    $a = agency();
    $link = as_($a, 'analyst')->postJson("/api/brands/{$a['brands'][0]}/connection-requests", ['email' => 'c@ejemplo.test', 'platforms' => ['facebook']])->assertCreated()->json('link');
    $token = basename($link);
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->getJson("/api/public/connect/$token")->assertOk()->assertJsonPath('brand', 'Marca uno')->assertJsonPath('networks.0.platform', 'facebook')->assertJsonCount(1, 'networks');
    $this->postJson("/api/public/connect/$token/start", ['platform' => 'tiktok'])->assertStatus(422);
    $state = $this->postJson("/api/public/connect/$token/start", ['platform' => 'facebook'])->assertOk()->json('state');
    // El «state» de un enlace no sirve en la sesión de la agencia.
    $p = $this->postJson("/api/public/connect/$token/complete", ['state' => $state, 'code' => 'codigo'])->assertOk();
    $this->postJson("/api/public/connect/$token/select", ['pending' => $p->json('pending'), 'accounts' => ['facebook:222']])->assertCreated()->assertJsonPath('connected', 1);
    expect(row("SELECT display_name FROM social_accounts WHERE tenant_id = ? AND external_account_id = '222'", [$a['tenant']])->display_name)->toBe('Otra página');
    row("UPDATE connection_requests SET expires_at = now() - interval '1 minute' WHERE tenant_id = ? RETURNING id", [$a['tenant']]);
    $this->getJson("/api/public/connect/$token")->assertStatus(410);
    $this->getJson('/api/public/connect/'.str_repeat('a', 48))->assertNotFound();
});

function scheduled_now(array $a, string $account, string $format, array $extra = []): array
{
    $id = draft($a, 0, 'designer', $extra + ['variants' => [['social_account_id' => $account, 'format' => $format, 'scheduled_at' => now()->addDay()->toIso8601String()]]]);
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertOk();

    return [$id, row('SELECT id FROM content_variants WHERE content_item_id = ?', [$id])->id];
}

it('PUB-01 enviada no es publicada: solo la confirmación de la red la marca, con su identificador y enlace', function () {
    live();
    Sleep::fake();
    Storage::fake('local');
    $a = agency();
    authorize_account($a, $a['accounts'][0], 'instagram');
    Http::fake([
        'graph.facebook.com/v26.0/*/media' => Http::response(['id' => 'cont-1']),
        'graph.facebook.com/v26.0/cont-1*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED']),
        'graph.facebook.com/v26.0/*/media_publish' => Http::response(['id' => 'post-77']),
        'graph.facebook.com/v26.0/post-77*' => Http::response(['permalink' => 'https://www.instagram.com/p/abc/']),
    ]);
    $m = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => UploadedFile::fake()->image('f.jpg', 1080, 1080)], ['Accept' => 'application/json'])->assertCreated()->json('id');
    [$id, $v] = scheduled_now($a, $a['accounts'][0], 'feed', ['media_asset_ids' => [$m]]);
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('variants.0.stage', 'scheduled');

    PublishVariantJob::dispatchSync($a['tenant'], $v);
    $s = as_($a, 'designer')->getJson("/api/content/$id");
    $s->assertJsonPath('status', 'publishing')->assertJsonPath('variants.0.stage', 'submitted')->assertJsonPath('variants.0.permalink', null);
    expect(row('SELECT 1 AS x FROM external_posts WHERE content_variant_id = ?', [$v]))->toBeNull();

    ConfirmPublicationJob::dispatchSync($a['tenant'], $v);          // la red sigue procesando
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('variants.0.stage', 'submitted');
    ConfirmPublicationJob::dispatchSync($a['tenant'], $v);
    $s = as_($a, 'designer')->getJson("/api/content/$id");
    $s->assertJsonPath('status', 'published')->assertJsonPath('variants.0.stage', 'confirmed')->assertJsonPath('variants.0.permalink', 'https://www.instagram.com/p/abc/')->assertJsonPath('variants.0.is_demo', false);
    expect(row('SELECT external_post_id AS x FROM external_posts WHERE content_variant_id = ?', [$v])->x)->toBe('post-77')
        ->and(array_column(DB::connection('platform')->select('SELECT event FROM publish_events WHERE content_variant_id = ? ORDER BY id', [$v]), 'event'))->toContain('requested', 'submitted', 'confirmed');
    // Ningún acceso viaja en la dirección de las llamadas.
    Http::assertNotSent(fn ($q) => str_contains($q->url(), 'token-de-la-red'));
});

it('PUB-01 si la red rechaza el archivo queda en error con su motivo', function () {
    live();
    Storage::fake('local');
    $a = agency();
    authorize_account($a, $a['accounts'][0], 'instagram');
    Http::fake(['graph.facebook.com/v26.0/*/media' => Http::response(['id' => 'cont-2']), 'graph.facebook.com/v26.0/cont-2*' => Http::response(['status_code' => 'ERROR', 'status' => 'Error: aspect ratio'])]);
    $m = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => UploadedFile::fake()->image('f.jpg', 1080, 1080)], ['Accept' => 'application/json'])->json('id');
    [$id, $v] = scheduled_now($a, $a['accounts'][0], 'feed', ['media_asset_ids' => [$m]]);
    PublishVariantJob::dispatchSync($a['tenant'], $v);
    ConfirmPublicationJob::dispatchSync($a['tenant'], $v);
    $s = as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('status', 'failed');
    expect($s->json('variants.0.last_error'))->toContain('aspect ratio');
});

it('PUB-07 un acceso revocado detiene los reintentos y pide reconectar; una red caída a mitad del envío no se repite sola', function () {
    live();
    $a = agency();
    $fb = row("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, status) VALUES (?, ?, 'facebook', ?, 'Página', 'connected') RETURNING id", [$a['tenant'], $a['brands'][0], 'p-'.uniqid()])->id;
    authorize_account($a, $fb, 'facebook');
    Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['error' => ['message' => 'Error validating access token', 'code' => 190]], 400)->push('caído', 500)]);
    [$id, $v] = scheduled_now($a, $fb, 'feed', ['media_asset_ids' => []]);
    PublishVariantJob::dispatchSync($a['tenant'], $v);
    expect(row('SELECT status FROM social_accounts WHERE id = ?', [$fb])->status)->toBe('expired');
    $r = row('SELECT status, next_retry_at FROM content_variants WHERE id = ?', [$v]);
    expect([$r->status, $r->next_retry_at])->toBe(['failed', null]);
    expect(as_($a, 'designer')->postJson("/api/queue/$v/retry")->assertStatus(422)->json('message'))->toContain('Vuelve a conectarla');
    row("UPDATE social_accounts SET status = 'connected' WHERE id = ? RETURNING id", [$fb]);
    as_($a, 'designer')->postJson("/api/queue/$v/retry");
    $r = row('SELECT status, next_retry_at, last_error FROM content_variants WHERE id = ?', [$v]);
    expect([$r->status, $r->next_retry_at])->toBe(['failed', null])->and($r->last_error)->toContain('Revisa la cuenta en la red');
});

it('CON-01 TikTok, LinkedIn y Google arman su dirección oficial de autorización con sus permisos', function (string $group, string $host, string $param, string $scope) {
    live();
    $a = agency();
    $url = as_($a, 'admin')->postJson("/api/brands/{$a['brands'][0]}/connections/$group/start")->assertOk()->json('authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect(parse_url($url, PHP_URL_HOST))->toBe($host)->and($q)->toHaveKey($param)->and($q['scope'])->toContain($scope)->and($q['redirect_uri'])->toEndWith("/conexiones/callback/$group");
})->with([
    ['tiktok', 'www.tiktok.com', 'client_key', 'video.publish'],
    ['linkedin', 'www.linkedin.com', 'client_id', 'w_organization_social'],
    ['google', 'accounts.google.com', 'client_id', 'youtube.upload'],
]);

it('PUB-02 avisa antes de publicar si las fotos no se pueden descargar desde Internet', function () {
    live();
    config(['plannio.urls.media' => 'http://localhost:3000']);
    $a = agency();
    authorize_account($a, $a['accounts'][0], 'instagram');
    $id = draft($a);
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('variants.0.blocker.code', 'no_public_url');
    as_($a, 'designer')->postJson("/api/content/$id/publish-now")->assertStatus(422)->assertJsonPath('code', 'no_public_url');
});
