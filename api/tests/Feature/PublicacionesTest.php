<?php

use App\Integrations\Fake\FakeConnector;
use App\Jobs\DispatchCrmOutboxJob;
use App\Publishing\RetryPolicy;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Support\Facades\DB;

it('APR-01/02 flujo completo: borrador → aprobación → cambios → aprobación → programada', function () {
    $a = agency();
    $id = draft($a, 0, 'designer', ['approval_required' => true]);
    // No se programa sin la aprobación del cliente.
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertStatus(422)->assertJsonPath('message', 'Esta publicación necesita la aprobación del cliente antes de programarse.');
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_approver')->getJson('/api/notifications')->assertOk()->assertJsonPath('data.0.kind', 'approval_requested');
    as_($a, 'client_approver')->postJson("/api/content/$id/request-changes", ['comment' => ''])->assertStatus(422)->assertJsonPath('errors.comment.0', 'Cuéntale a la agencia qué cambiar.');
    as_($a, 'client_approver')->postJson("/api/content/$id/request-changes", ['comment' => 'Cambien la foto, por favor.'])->assertOk();
    $item = as_($a, 'designer')->getJson("/api/content/$id")->assertOk();
    $item->assertJsonPath('status', 'changes_requested')->assertJsonPath('comments.0.body', 'Cambien la foto, por favor.')->assertJsonPath('comments.0.audience', 'client');
    as_($a, 'designer')->getJson('/api/notifications')->assertJsonPath('data.0.kind', 'changes_requested');
    as_($a, 'client_approver')->postJson("/api/content/$id/approve")->assertStatus(422);   // ya no está pendiente
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_approver')->postJson("/api/content/$id/approve")->assertOk()->assertJsonPath('status', 'scheduled');
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('variants.0.status', 'scheduled')->assertJsonPath('approval.status', 'approved');
    // Si la agencia edita lo ya aprobado, vuelve a borrador: se publica exactamente lo que el cliente aprobó.
    $v = as_($a, 'designer')->getJson("/api/content/$id")->json('lock_version');
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Editada tras aprobar', 'lock_version' => $v, 'approval_required' => true])->assertOk()->assertJsonPath('status', 'draft');
});

it('PUB-01 publicar en modo de prueba queda marcado como DEMO y nunca como publicación real', function () {
    $a = agency();
    withTokens($a);
    $id = draft($a);
    $r = as_($a, 'designer')->postJson("/api/content/$id/publish-now")->assertOk();
    $r->assertJsonPath('demo', true)->assertJsonPath('item.status', 'published');
    expect($r->json('message'))->toBe('Prueba automática: no se publicó en ninguna red.');
    $show = as_($a, 'designer')->getJson("/api/content/$id");
    $show->assertJsonPath('variants.0.status', 'published')->assertJsonPath('variants.0.is_demo', true)->assertJsonPath('variants.0.permalink', null);
    expect($show->json('attempts.0.outcome'))->toBe('success');
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Cambiar lo publicado', 'lock_version' => $show->json('lock_version')])->assertStatus(422);
    as_($a, 'admin')->deleteJson("/api/content/$id")->assertStatus(422);
});

it('PUB-07 un error temporal entra a la cola con reintentos de 1, 3, 9, 27 y 81 minutos y máximo cinco intentos', function () {
    $policy = new RetryPolicy(5, 60, 3, 7200, 0.0);
    expect(array_map(fn ($n) => $policy->backoff($n) / 60, [1, 2, 3, 4, 5]))->toEqual([1, 3, 9, 27, 81])->and($policy->maxAttempts())->toBe(5);

    $a = agency();
    $id = draft($a);                                                          // sin credenciales guardadas: el intento falla
    as_($a, 'designer')->postJson("/api/content/$id/publish-now")->assertOk();
    $q = as_($a, 'designer')->getJson('/api/queue')->assertOk();
    expect($q->json('retry_minutes'))->toBe([1, 3, 9, 27, 81])->and($q->json('max_attempts'))->toBe(5);
    $row = collect($q->json('data'))->firstWhere('content_item_id', $id);
    expect($row)->not->toBeNull()->and($row['status'])->toBeIn(['retrying', 'failed'])->and($row['attempts'])->toBe(1);
    // Al quedar disponibles las credenciales, el reintento manual publica.
    withTokens($a);
    as_($a, 'client_viewer')->postJson("/api/queue/{$row['id']}/retry")->assertForbidden();
    as_($a, 'designer')->postJson("/api/queue/{$row['id']}/retry")->assertOk();
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('status', 'published');
    // Cada intento quedó registrado (solo inserción) con su clave de idempotencia.
    $n = DB::connection('platform')->select('SELECT idempotency_key, outcome FROM publish_attempts WHERE content_variant_id = ? ORDER BY attempted_at', [$row['id']]);
    expect(count($n))->toBe(2)->and($n[0]->outcome)->not->toBe('success')->and($n[1]->outcome)->toBe('success')->and($n[0]->idempotency_key)->not->toBe($n[1]->idempotency_key);
});

it('PUB-03 TikTok exige privacidad y consentimiento, y no admite contenido de marca en privado', function () {
    $a = agency();
    $tt = DB::connection('platform')->transaction(function () use ($a) {
        DB::connection('platform')->statement("SELECT set_config('app.tenant_id', ?, true)", [$a['tenant']]);

        return DB::connection('platform')->selectOne("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, status) VALUES (?, ?, 'tiktok', ?, 'TikTok de prueba', 'connected') RETURNING id", [$a['tenant'], $a['brands'][0], 'tt-'.uniqid()])->id;
    });
    $base = ['brand_id' => $a['brands'][0], 'title' => 'Video'];
    $v = ['social_account_id' => $tt, 'format' => 'tiktok_video'];
    as_($a, 'designer')->postJson('/api/content', $base + ['variants' => [$v]])->assertStatus(422)->assertJsonPath('message', 'TikTok exige elegir la privacidad y aceptar su declaración.');
    as_($a, 'designer')->postJson('/api/content', $base + ['variants' => [$v + ['tiktok' => ['privacy_level' => 'PUBLIC_TO_EVERYONE']]]])->assertStatus(422);
    as_($a, 'designer')->postJson('/api/content', $base + ['variants' => [$v + ['tiktok' => ['privacy_level' => 'SELF_ONLY', 'consent' => true, 'commercial_branded_content' => true]]]])->assertStatus(422);
    $id = as_($a, 'designer')->postJson('/api/content', $base + ['variants' => [$v + ['tiktok' => ['privacy_level' => 'PUBLIC_TO_EVERYONE', 'consent' => true]]]])->assertCreated()->json('id');
    $o = DB::connection('platform')->selectOne('SELECT o.* FROM content_variant_tiktok_options o JOIN content_variants cv ON cv.id = o.content_variant_id WHERE cv.content_item_id = ?', [$id]);
    expect($o->allow_comment)->toBeFalse()->and($o->allow_duet)->toBeFalse()->and($o->allow_stitch)->toBeFalse();   // apagados por defecto
});

it('PUB-04/06 mover, cancelar y deshacer; y la edición simultánea no pisa cambios (lock_version)', function () {
    $a = agency();
    $id = draft($a);
    as_($a, 'designer')->postJson("/api/content/$id/move", ['scheduled_at' => now()->subDay()->toIso8601String()])->assertStatus(422);
    as_($a, 'designer')->postJson("/api/content/$id/move", ['scheduled_at' => now()->addDays(4)->toIso8601String()])->assertOk();
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertOk()->assertJsonPath('status', 'scheduled');
    $undo = as_($a, 'designer')->postJson("/api/content/$id/cancel")->assertOk()->json('undo');
    expect($undo)->toBe("/content/$id/restore");
    as_($a, 'designer')->postJson("/api/content/$id/restore")->assertOk();
    // PUB-06: «Deshacer» devuelve el estado anterior, no un borrador.
    $item = as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('status', 'scheduled');
    $v = $item->json('lock_version');
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Primera edición', 'lock_version' => $v])->assertOk();
    as_($a, 'admin')->putJson("/api/content/$id", ['title' => 'Edición vieja', 'lock_version' => $v])->assertStatus(409);
    // El diseñador no tiene content.delete; el administrador sí, con «Deshacer».
    as_($a, 'designer')->deleteJson("/api/content/$id")->assertForbidden();
    as_($a, 'admin')->deleteJson("/api/content/$id")->assertOk()->assertJsonPath('undo', "/content/$id/restore");
    as_($a, 'admin')->getJson("/api/content/$id")->assertNotFound();
    as_($a, 'admin')->postJson("/api/content/$id/restore")->assertOk();
});

it('EQP-05 duplica a otras marcas como borrador y usa solo las cuentas de cada marca de destino', function () {
    $a = agency();
    $id = draft($a);
    $ids = as_($a, 'designer')->postJson("/api/content/$id/duplicate", ['brand_ids' => $a['brands']])->assertCreated()->json('ids');
    expect($ids)->toHaveCount(2);
    as_($a, 'designer')->getJson("/api/content/{$ids[1]}")->assertJsonPath('status', 'draft')->assertJsonPath('brand_id', $a['brands'][1])
        ->assertJsonCount(1, 'variants')->assertJsonPath('variants.0.social_account_id', $a['accounts'][1]);
});

it('CON-01 conectar en modo de prueba guarda los tokens cifrados y la API nunca los devuelve', function () {
    $a = agency();
    $start = as_($a, 'admin')->postJson("/api/brands/{$a['brands'][0]}/connections/meta/start")->assertOk();
    $start->assertJsonPath('demo', true)->assertJsonPath('authorization_url', null);
    // Otra persona no puede completar una autorización ajena, y el «state» es de un solo uso.
    as_($a, 'owner')->postJson('/api/connections/complete', ['state' => $start->json('state')])->assertForbidden();
    $s2 = as_($a, 'admin')->postJson("/api/brands/{$a['brands'][0]}/connections/meta/start")->json('state');
    $done = as_($a, 'admin')->postJson('/api/connections/complete', ['state' => $s2])->assertOk()->assertJsonPath('demo', true);
    [$pending, $found] = [$done->json('pending'), $done->json('accounts')];
    as_($a, 'admin')->postJson('/api/connections/complete', ['state' => $s2])->assertStatus(419);
    // Nada se guarda hasta que la persona elige las cuentas, y solo puede elegirlas quien autorizó.
    expect(row('SELECT 1 AS x FROM account_credentials WHERE tenant_id = ?', [$a['tenant']]))->toBeNull();
    as_($a, 'owner')->postJson('/api/connections/select', ['pending' => $pending, 'accounts' => ['x']])->assertForbidden();
    as_($a, 'admin')->postJson('/api/connections/select', ['pending' => $pending, 'accounts' => []])->assertStatus(422);
    as_($a, 'admin')->postJson('/api/connections/select', ['pending' => $pending, 'accounts' => array_column($found, 'key')])->assertCreated()->assertJsonPath('connected', count($found));
    $list = as_($a, 'admin')->getJson("/api/brands/{$a['brands'][0]}/connections")->assertOk();
    expect(json_encode($list->json()))->not->toContain('fake-access')->not->toContain('token_enc');
    $raw = DB::connection('platform')->selectOne("SELECT encode(access_token_enc, 'escape') AS t FROM account_credentials WHERE tenant_id = ? LIMIT 1", [$a['tenant']])->t;
    expect($raw)->not->toContain('fake-access');
    TenantContext::run($a['tenant'], function () {
        $id = DB::selectOne('SELECT social_account_id AS id FROM account_credentials LIMIT 1')->id;
        expect(app(TokenVault::class)->tokensFor($id)->accessToken)->toStartWith('fake-access-');
    });
    // SEG-02: al desconectar se eliminan las credenciales.
    $acc = collect($list->json('accounts'))->firstWhere('platform_code', 'facebook')['id'];
    as_($a, 'designer')->deleteJson("/api/connections/$acc")->assertForbidden();
    as_($a, 'admin')->deleteJson("/api/connections/$acc")->assertOk();
    expect(DB::connection('platform')->selectOne('SELECT 1 AS x FROM account_credentials WHERE social_account_id = ?', [$acc]))->toBeNull();
});

it('EQP-01 tareas: crear, mover entre columnas y contador de las mías', function () {
    $a = agency();
    $t = as_($a, 'admin')->postJson('/api/tasks', ['title' => 'Preparar parrilla', 'brand_id' => $a['brands'][0], 'assignee_id' => $a['memberships']['designer'], 'due_on' => now()->subDay()->toDateString()])->assertCreated()->json();
    as_($a, 'admin')->postJson('/api/tasks', ['title' => 'x', 'assignee_id' => $a['memberships']['client_viewer']])->assertStatus(422);   // un cliente no recibe tareas
    $list = as_($a, 'designer')->getJson('/api/tasks')->assertOk();
    expect($list->json('mine_open'))->toBe(1)->and($list->json('data.0.overdue'))->toBeTrue();
    as_($a, 'designer')->putJson("/api/tasks/{$t['id']}", ['status' => 'done', 'lock_version' => $t['lock_version']])->assertOk()->assertJsonPath('status', 'done');
    as_($a, 'designer')->putJson("/api/tasks/{$t['id']}", ['status' => 'todo', 'lock_version' => $t['lock_version']])->assertStatus(409);
    expect(as_($a, 'designer')->getJson('/api/tasks')->json('mine_open'))->toBe(0);
});

it('MED-01 la biblioteca acepta solo imágenes y video reales y limita por marca', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $a = agency();
    $png = Illuminate\Http\UploadedFile::fake()->image('foto.png', 40, 30);
    $id = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => $png], ['Accept' => 'application/json'])->assertCreated()->json('id');
    $tmp = tempnam(sys_get_temp_dir(), 'up');
    file_put_contents($tmp, '<?php echo 1; ?>');
    $php = new Illuminate\Http\UploadedFile($tmp, 'foto.png', 'image/png', null, true);   // se hace pasar por imagen
    as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => $php], ['Accept' => 'application/json'])->assertStatus(422);
    as_($a, 'client_viewer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => $png], ['Accept' => 'application/json'])->assertForbidden();
    $gif = Illuminate\Http\UploadedFile::fake()->image('animado.gif', 10, 10);
    as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => $gif], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('message', '«animado.gif» no es un formato admitido. Sube una foto (JPG, PNG o WebP) o un video (MP4, MOV o WebM).');
    as_($a, 'client_viewer')->get("/api/media/$id/file")->assertOk()->assertHeader('Content-Type', 'image/png');
    $b = agency();
    as_($b, 'owner')->get("/api/media/$id/file", ['Accept' => 'application/json'])->assertNotFound();
    as_($a, 'designer')->deleteJson("/api/media/$id")->assertOk()->assertJsonPath('undo', "/media/$id/restore");
});

it('REP-03 el análisis con IA de prueba respeta la cuota de 4 por marca y mes', function () {
    $a = agency();
    as_($a, 'analyst')->postJson("/api/brands/{$a['brands'][0]}/analyses")->assertStatus(422)->assertJsonPath('code', 'no_metrics');   // sin métricas no se inventa un análisis
    metrics($a, 0);
    metrics($a, 1);
    foreach (range(1, 4) as $i) {
        as_($a, 'analyst')->postJson("/api/brands/{$a['brands'][0]}/analyses")->assertCreated()->assertJsonPath('demo', true);
    }
    as_($a, 'analyst')->postJson("/api/brands/{$a['brands'][0]}/analyses")->assertStatus(422)->assertJsonPath('code', 'quota_exceeded');
    as_($a, 'analyst')->getJson("/api/brands/{$a['brands'][0]}/analyses")->assertOk()->assertJsonPath('quota.used', 4)->assertJsonPath('quota.limit', 4)->assertJsonPath('demo', true);
    as_($a, 'analyst')->postJson("/api/brands/{$a['brands'][1]}/analyses")->assertCreated();     // la cuota es por marca
});

it('CRM-01 el outbox reintenta a 1, 3, 9, 27 y 81 minutos y falla al quinto intento', function () {
    expect(array_map(fn ($n) => DispatchCrmOutboxJob::next(false, $n), [1, 2, 3, 4, 5]))
        ->toBe([['retrying', 1], ['retrying', 3], ['retrying', 9], ['retrying', 27], ['failed', 0]]);
    expect(DispatchCrmOutboxJob::next(true, 1))->toBe(['sent', 0]);
});

it('producción no arranca con conectores de prueba, IA de prueba ni cuentas demo', function () {
    $provider = new App\Providers\AppServiceProvider($this->app);
    app()->detectEnvironment(fn () => 'production');
    try {
        expect(fn () => $provider->boot())->toThrow(RuntimeException::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect((new FakeConnector('facebook'))->supportsPublishing())->toBeTrue();
});
