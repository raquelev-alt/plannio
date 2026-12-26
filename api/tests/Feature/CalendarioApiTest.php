<?php

use App\Publishing\Jobs\GenerateRecurringContentJob;
use App\Support\RemoteFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function social(array $a, string $platform, int $brand = 0): string
{
    return row("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, status) VALUES (?, ?, ?, ?, ?, 'connected') RETURNING id",
        [$a['tenant'], $a['brands'][$brand], $platform, $platform.'-'.uniqid(), "Cuenta $platform"])->id;
}

function ids(Illuminate\Testing\TestResponse $r): array
{
    return array_column($r->assertOk()->json('data'), 'id');
}

function csv(array $rows): string
{
    return "fecha,hora,marca,red,formato,texto,enlace del archivo\n".implode("\n", $rows);
}

it('PUB-04 filtra por marca, cliente, red, campaña y estado', function () {
    $a = agency();
    $client = as_($a, 'admin')->postJson('/api/clients', ['name' => 'Grupo Prueba'])->assertCreated()->json('id');
    DB::connection('platform')->update('UPDATE brands SET client_id = ? WHERE id = ?', [$client, $a['brands'][0]]);
    $camp = as_($a, 'designer')->postJson('/api/campaigns', ['brand_id' => $a['brands'][0], 'name' => 'Navidad', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'])->assertCreated()->json('id');
    $one = draft($a, 0, 'designer', ['campaign_id' => $camp]);
    $two = draft($a, 1);
    as_($a, 'designer')->postJson("/api/content/$two/schedule")->assertOk();
    $get = fn (string $q) => ids(as_($a, 'designer')->getJson('/api/content?'.$q));
    expect($get("client_id=$client"))->toBe([$one])->and($get("campaign_id=$camp"))->toBe([$one])->and($get('brand_id='.$a['brands'][1]))->toBe([$two])
        ->and($get('status=scheduled'))->toBe([$two])->and($get('status=scheduled,draft'))->toHaveCount(2)
        ->and($get('platform=instagram'))->toHaveCount(2)->and($get('platform=tiktok'))->toBe([]);
    as_($a, 'designer')->getJson("/api/content?campaign_id=$camp")->assertJsonPath('data.0.campaign_name', 'Navidad')->assertJsonPath('data.0.client_name', 'Grupo Prueba');
});

it('PUB-04 la lista trae miniatura y las acciones permitidas para cada rol', function () {
    Storage::fake('local');
    $a = agency();
    $m = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => UploadedFile::fake()->image('f.png', 20, 20)], ['Accept' => 'application/json'])->json('id');
    $id = draft($a, 0, 'designer', ['media_asset_ids' => [$m]]);
    $can = fn (string $role) => as_($a, $role)->getJson('/api/content')->assertJsonPath('data.0.thumb.id', $m)->json('data.0.can');
    expect($can('designer'))->toMatchArray(['edit' => true, 'move' => true, 'delete' => false, 'request_approval' => true])
        ->and($can('admin'))->toMatchArray(['edit' => true, 'delete' => true]);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    expect($can('client_viewer'))->toMatchArray(['edit' => false, 'move' => false, 'delete' => false, 'decide' => false, 'duplicate' => false])
        ->and($can('client_approver'))->toMatchArray(['edit' => false, 'decide' => true]);
});

it('PUB-04 los borradores sin fecha se piden aparte del rango', function () {
    $a = agency();
    $id = draft($a, 0, 'designer', ['variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'feed']]]);
    $range = 'from=2030-01-01&to=2030-02-01';
    expect(ids(as_($a, 'designer')->getJson("/api/content?$range")))->toBe([])->and(ids(as_($a, 'designer')->getJson("/api/content?$range&undated=1")))->toBe([$id]);
});

it('PUB-05 el detalle trae historial con autores, resultados y opciones por red', function () {
    $a = agency();
    withTokens($a);
    $gb = social($a, 'google_business');
    $id = draft($a, 0, 'designer', ['variants' => [
        ['social_account_id' => $a['accounts'][0], 'format' => 'feed', 'scheduled_at' => now()->addDays(2)->toIso8601String()],
        ['social_account_id' => $gb, 'format' => 'gbp_update', 'cta_type' => 'book', 'cta_url' => 'https://ejemplo.pe/reservas', 'scheduled_at' => now()->addDays(2)->toIso8601String()],
    ]]);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_approver')->postJson("/api/content/$id/approve")->assertOk();
    $r = as_($a, 'designer')->getJson("/api/content/$id")->assertOk()->assertJsonPath('brand_name', 'Marca uno');
    expect(array_column($r->json('history'), 'action'))->toBe(['content.created', 'content.approval_requested', 'content.approved'])
        ->and($r->json('history.2.actor'))->toBe('Persona client_approver')
        ->and(collect($r->json('variants'))->firstWhere('platform_code', 'google_business'))->toMatchArray(['cta_type' => 'book', 'cta_url' => 'https://ejemplo.pe/reservas']);
    expect(as_($a, 'client_viewer')->getJson("/api/content/$id")->assertOk()->json('history'))->toHaveCount(2);   // el cliente solo ve la aprobación

    $post = row("INSERT INTO external_posts (tenant_id, social_account_id, external_post_id, content_variant_id, published_at) SELECT tenant_id, social_account_id, ?, id, now() FROM content_variants WHERE content_item_id = ? AND platform_code = 'instagram' RETURNING id", ['ig-real-'.uniqid(), $id])->id;
    foreach ([['ig.post_reach', '2026-12-01', 100], ['ig.post_reach', '2026-12-02', 250], ['ig.post_saves', '2026-12-02', 9]] as [$code, $on, $v]) {
        DB::connection('platform')->insert('INSERT INTO post_metrics_daily (tenant_id, external_post_id, metric_on, metric_code, value) VALUES (?,?,?,?,?)', [$a['tenant'], $post, $on, $code, $v]);
    }
    $res = as_($a, 'designer')->getJson("/api/content/$id")->json('results');
    expect((float) $res['totals']['reach'])->toBe(250.0)->and((float) $res['totals']['saves'])->toBe(9.0)->and($res['totals']['clicks'])->toBeNull();
});

it('PUB-01 el botón de Google solo se acepta en Google Business y con un enlace seguro', function (array $v) {
    $a = agency();
    as_($a, 'designer')->postJson('/api/content', ['brand_id' => $a['brands'][0], 'title' => 'Botón', 'variants' => [$v + ['social_account_id' => $a['accounts'][0], 'format' => 'feed']]])->assertStatus(422);
})->with([[['cta_type' => 'book', 'cta_url' => 'https://ejemplo.pe']], [['cta_type' => 'comprar']], [['cta_type' => 'book', 'cta_url' => 'javascript:alert(1)']]]);

it('PUB-05 el recordatorio llega por correo al cliente aprobador, una vez por solicitud', function () {
    $a = agency();
    $id = draft($a);
    as_($a, 'designer')->postJson("/api/content/$id/remind")->assertStatus(422);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_approver')->postJson("/api/content/$id/remind")->assertForbidden();
    as_($a, 'designer')->postJson("/api/content/$id/remind")->assertOk()->assertJsonPath('sent', 1);
    $mails = app('mailer')->getSymfonyTransport()->messages();
    expect($mails->last()->getEnvelope()->getRecipients()[0]->getAddress())->toStartWith('client_approver@');
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('approval.reminded', true)->assertJsonPath('can.remind', false);
    as_($a, 'designer')->postJson("/api/content/$id/remind")->assertStatus(422);
});

it('PUB-04 trae las fechas comerciales del rango y las que están por confirmar', function () {
    $a = agency();
    DB::connection('platform')->insert("INSERT INTO custom_dates (tenant_id, brand_id, name, date_on, repeats_yearly) VALUES (?,?,'Aniversario','2020-12-10',true)", [$a['tenant'], $a['brands'][0]]);
    $d = as_($a, 'designer')->getJson('/api/calendar/dates?from=2026-12-01&to=2027-01-01')->assertOk();
    $names = array_column($d->json('data'), 'name');
    expect($names)->toContain('Navidad')->toContain('Aniversario')->not->toContain('Día de la Madre')
        ->and(collect($d->json('data'))->firstWhere('name', 'Aniversario')['date_on'])->toBe('2026-12-10')
        ->and(array_column($d->json('unconfirmed'), 'name'))->toContain('Cyber Wow');
    $b = agency();
    expect(array_column(as_($b, 'designer')->getJson('/api/calendar/dates?from=2026-12-01&to=2027-01-01')->json('data'), 'name'))->not->toContain('Aniversario');
});

it('PUB-04 las campañas se limitan a la marca y a la agencia', function () {
    $a = agency();
    $b = agency();
    $c = as_($b, 'designer')->postJson('/api/campaigns', ['brand_id' => $b['brands'][0], 'name' => 'Ajena', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'])->assertCreated()->json('id');
    as_($a, 'client_viewer')->postJson('/api/campaigns', ['brand_id' => $a['brands'][0], 'name' => 'Sin permiso', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'])->assertForbidden();
    as_($a, 'designer')->postJson('/api/content', ['brand_id' => $a['brands'][0], 'title' => 'Con campaña ajena', 'campaign_id' => $c])->assertStatus(422);
    expect(as_($a, 'designer')->getJson('/api/campaigns')->json('data'))->toBe([]);
});

it('PUB-01 el mejor horario sale de la actividad de la audiencia de la marca', function () {
    $a = agency();
    foreach ([[3, 19, 0.9], [3, 20, 0.7], [5, 12, 0.8]] as [$w, $h, $s]) {
        DB::connection('platform')->insert('INSERT INTO audience_activity (tenant_id, social_account_id, weekday, hour, score) VALUES (?,?,?,?,?)', [$a['tenant'], $a['accounts'][0], $w, $h, $s]);
    }
    as_($a, 'designer')->getJson("/api/brands/{$a['brands'][0]}/best-times")->assertOk()->assertJsonPath('data.0.weekday', 3)->assertJsonPath('data.0.hour', 19)->assertJsonPath('demo', true);
    as_($a, 'designer')->getJson("/api/brands/{$a['brands'][1]}/best-times")->assertJsonPath('data', []);
    as_(agency(), 'designer')->getJson("/api/brands/{$a['brands'][0]}/best-times")->assertNotFound();
});

it('PUB-01 adaptar con IA devuelve un texto por red dentro de su límite y registra el consumo', function () {
    $a = agency();
    $r = as_($a, 'designer')->postJson('/api/content/adapt', ['brand_id' => $a['brands'][0], 'text' => 'Llegó el brunch. '.str_repeat('Reserva tu mesa hoy. ', 150), 'platforms' => ['instagram', 'google_business']])
        ->assertOk()->assertJsonPath('demo', true);
    expect(mb_strlen($r->json('texts.instagram')))->toBeLessThanOrEqual(2200)->and(mb_strlen($r->json('texts.google_business')))->toBeLessThanOrEqual(1500);
    expect(row("SELECT count(*) AS n FROM ai_text_generations WHERE tenant_id = ? AND purpose = 'adapt_per_network'", [$a['tenant']])->n)->toBe(1);
    as_($a, 'client_viewer')->postJson('/api/content/adapt', ['brand_id' => $a['brands'][0], 'text' => 'Hola', 'platforms' => ['instagram']])->assertForbidden();
});

it('PUB-01 repetir cada semana crea la siguiente publicación y se detiene al cancelar la original', function () {
    $a = agency();
    $t = now()->addDays(2)->startOfHour();
    $id = draft($a, 0, 'designer', ['recurrence' => ['frequency' => 'weekly', 'until_on' => $t->copy()->addDays(20)->toDateString()],
        'variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'feed', 'scheduled_at' => $t->toIso8601String()]]]);
    $run = fn () => (new GenerateRecurringContentJob)->handle();
    $all = fn () => as_($a, 'designer')->getJson('/api/content')->json('data');
    $run();
    expect($all())->toHaveCount(1);                                   // un borrador no se repite
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertOk();
    $run();
    expect($all())->toHaveCount(1);                                   // la siguiente cae a más de 7 días
    $this->travel(3)->days();
    DB::connection('platform')->update("UPDATE content_recurrences SET next_run_at = next_run_at - interval '3 days' WHERE content_item_id = ?", [$id]);
    $run();
    $run();                                                           // repetir el trabajo no duplica
    $new = collect($all())->firstWhere('id', '!=', $id);
    expect($all())->toHaveCount(2)->and($new['status'])->toBe('scheduled')->and($new['title'])->toBe('Publicación de prueba');
    // Volver a guardar la repetición no crea de nuevo la que ya existe.
    $v = as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('recurrence.frequency', 'weekly')->json('lock_version');
    DB::connection('platform')->update("UPDATE content_variants SET scheduled_at = scheduled_at + interval '4 days' WHERE content_item_id = ?", [$id]);
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Publicación de prueba', 'base_text' => 'Texto de prueba', 'lock_version' => $v, 'recurrence' => ['frequency' => 'weekly']])->assertOk();
    DB::connection('platform')->update('UPDATE content_recurrences SET next_run_at = (SELECT min(cv.scheduled_at) FROM content_variants cv WHERE cv.content_item_id = ?) WHERE content_item_id = ?', [$new['id'], $id]);
    $run();
    expect($all())->toHaveCount(2);
    as_($a, 'designer')->postJson("/api/content/$id/cancel")->assertOk();
    DB::connection('platform')->update('UPDATE content_recurrences SET next_run_at = now() WHERE content_item_id = ?', [$id]);
    $run();
    expect($all())->toHaveCount(2);
});

it('PUB-04 mover una publicación que se repite mueve también la serie', function () {
    $a = agency();
    $t = now()->addDays(2)->startOfHour();
    $id = draft($a, 0, 'designer', ['recurrence' => ['frequency' => 'weekly'], 'variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'feed', 'scheduled_at' => $t->toIso8601String()]]]);
    as_($a, 'designer')->postJson("/api/content/$id/move", ['scheduled_at' => $t->copy()->addDays(2)->toIso8601String()])->assertOk();
    expect(strtotime(row('SELECT next_run_at FROM content_recurrences WHERE content_item_id = ?', [$id])->next_run_at))->toBe($t->copy()->addDays(9)->timestamp);
});

it('PUB-01 la repetición mensual del día 31 usa el último día del mes', function () {
    $next = App\Publishing\Recurrence::next(new DateTimeImmutable('2027-01-31 19:00', new DateTimeZone('America/Lima')), 'monthly', 1, 31);
    expect($next->format('Y-m-d H:i'))->toBe('2027-02-28 19:00')
        ->and(App\Publishing\Recurrence::next($next, 'monthly', 1, 31)->format('Y-m-d H:i'))->toBe('2027-03-31 19:00');
});

it('EQP-04 la vista previa del CSV valida cada fila', function () {
    $a = agency();
    $d = now('America/Lima')->addDays(3)->format('Y-m-d');
    $r = as_($a, 'designer')->postJson('/api/content/import/preview', ['csv' => csv([
        "$d,19:00,Marca uno,Instagram,Reel,\"Postre nuevo, de temporada\",",
        '2026-11-31,18:00,Marca uno,Instagram,Carrusel,Fecha que no existe,',
        "$d,12:00,Marca fantasma,Instagram,Post,Marca desconocida,",
        "$d,12:00,Marca uno,Facebook,Post,Red sin conectar,",
        "$d,12:00,Marca uno,Instagram,Video largo,Formato raro,",
        '2020-01-01,12:00,Marca uno,Instagram,Post,Fecha pasada,',
        "$d,12:00,Marca uno,Instagram,Post,Enlace inseguro,http://ejemplo.pe/a.png",
    ])])->assertOk();
    expect($r->json('valid'))->toBe(1)->and($r->json('rows.0.error'))->toBeNull()->and($r->json('rows.0.text'))->toBe('Postre nuevo, de temporada')->and($r->json('rows.0.format'))->toBe('reel')
        ->and(array_column($r->json('rows'), 'error'))->toBe([null, 'Fecha inválida', 'Marca no encontrada', 'Red no conectada', 'Formato no válido', 'La fecha ya pasó', 'El enlace debe empezar con https://']);
    as_($a, 'client_viewer')->postJson('/api/content/import/preview', ['csv' => csv([])])->assertForbidden();
});

it('EQP-04 importa solo las filas válidas y se puede deshacer', function () {
    $a = agency();
    $d = now('America/Lima')->addDays(3)->format('Y-m-d');
    $csv = csv(["$d;19:00;Marca uno;Instagram;Reel;Primera", "$d;20:00;marca-dos;Instagram;Post;Segunda", 'mal;20:00;Marca dos;Instagram;Post;Tercera']);
    $csv = str_replace(',', ';', $csv);
    $r = as_($a, 'designer')->postJson('/api/content/import', ['csv' => $csv, 'as_draft' => false])->assertCreated();
    expect($r->json('ids'))->toHaveCount(2);
    $one = as_($a, 'designer')->getJson('/api/content/'.$r->json('ids.0'))->assertJsonPath('status', 'scheduled')->assertJsonPath('title', 'Primera');
    expect((new DateTime($one->json('variants.0.scheduled_at')))->setTimezone(new DateTimeZone('America/Lima'))->format('Y-m-d H:i'))->toBe("$d 19:00");
    as_($a, 'analyst')->postJson('/api/content/import/undo', ['ids' => $r->json('ids')])->assertStatus(422);   // solo quien importó
    as_($a, 'designer')->postJson('/api/content/import/undo', ['ids' => $r->json('ids')])->assertOk()->assertJsonPath('removed', 2);
    expect(as_($a, 'designer')->getJson('/api/content')->json('data'))->toBe([]);
});

it('EQP-04 el archivo enlazado se guarda en la biblioteca y nunca se consulta la red interna', function () {
    Storage::fake('local');
    $img = UploadedFile::fake()->image('x.png', 30, 30);
    $png = (string) file_get_contents($img->getRealPath());
    Http::fake(['archivos.ejemplo.pe/*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);
    app()->instance(RemoteFile::class, new RemoteFile(fn (string $h) => $h === 'interno.ejemplo.pe' ? ['10.0.0.5'] : ['93.184.216.34']));
    $a = agency();
    $d = now('America/Lima')->addDays(3)->format('Y-m-d');
    $r = as_($a, 'designer')->postJson('/api/content/import', ['as_draft' => true, 'csv' => csv(["$d,19:00,Marca uno,Instagram,Post,Con foto,https://archivos.ejemplo.pe/foto.png", "$d,19:30,Marca uno,Instagram,Post,Interna,https://interno.ejemplo.pe/foto.png"])])->assertCreated();
    expect($r->json('ids'))->toHaveCount(1)->and($r->json('errors.0.row'))->toBe(3);
    as_($a, 'designer')->getJson('/api/content/'.$r->json('ids.0'))->assertJsonCount(1, 'media');
    Http::assertSentCount(1);
});

it('SEG-02 otra agencia no ve ni cambia nada del calendario', function () {
    $a = agency();
    $b = agency();
    $id = draft($a);
    as_($b, 'owner')->getJson("/api/content/$id")->assertNotFound();
    foreach (['remind', 'duplicate', 'move', 'cancel'] as $action) {
        as_($b, 'owner')->postJson("/api/content/$id/$action", ['scheduled_at' => now()->addDay()->toIso8601String()])->assertNotFound();
    }
    expect(as_($b, 'owner')->getJson('/api/content?brand_id='.$a['brands'][0])->json('data'))->toBe([]);
    as_($b, 'owner')->postJson('/api/content/import/undo', ['ids' => [$id]])->assertStatus(422);
});

it('PUB-04 las miniaturas no gastan el límite de peticiones de la aplicación', function () {
    Storage::fake((string) config('filesystems.default'));
    $a = agency();
    $id = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => UploadedFile::fake()->image('a.png', 20, 20)])->assertCreated()->json('id');
    $r = as_($a, 'designer')->get("/api/media/$id/file")->assertOk();
    expect((int) $r->headers->get('X-RateLimit-Limit'))->toBe(900)->and($r->headers->get('Cache-Control'))->toContain('no-store');
    expect((int) as_($a, 'designer')->getJson('/api/brands')->assertOk()->headers->get('X-RateLimit-Limit'))->toBe(300);
    expect((int) as_($a, 'designer')->postJson('/api/notifications/read')->headers->get('X-RateLimit-Limit'))->toBe(120);
});

it('CAL-01 al superar el límite de peticiones el mensaje está en español', function () {
    $a = agency();
    Illuminate\Support\Facades\RateLimiter::for('api', fn () => Illuminate\Cache\RateLimiting\Limit::perMinute(1)->by('prueba-limite'));
    as_($a, 'designer')->getJson('/api/brands')->assertOk();
    as_($a, 'designer')->getJson('/api/brands')->assertStatus(429)->assertJsonPath('message', 'Hiciste muchas acciones seguidas. Espera un momento y vuelve a intentar.');
});
