<?php

use App\Support\TenantContext;
use Database\Seeders\DemoModulesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Conversación de prueba con un mensaje recibido. */
function thread(array $a, int $brand = 0, string $kind = 'comment', string $text = '¿Tienen delivery?'): string
{
    $id = row("INSERT INTO inbox_threads (tenant_id, brand_id, social_account_id, kind, external_thread_id, contact_name, last_message_at) VALUES (?,?,?,?,?,'Rosa', now()) RETURNING id",
        [$a['tenant'], $a['brands'][$brand], $a['accounts'][$brand], $kind, uniqid('t-')])->id;
    row("INSERT INTO inbox_messages (tenant_id, thread_id, direction, body) VALUES (?,?,'in',?) RETURNING id", [$a['tenant'], $id, $text]);

    return $id;
}

it('INB-02 la bandeja muestra solo las conversaciones de las marcas asignadas y nunca a los clientes', function () {
    $a = agency();
    $b = agency();
    $one = thread($a, 0);
    $two = thread($a, 1, 'direct_message', 'Quiero una cotización');
    thread($b, 0);
    DB::connection('platform')->delete('DELETE FROM brand_members WHERE brand_id = ? AND membership_id = ?', [$a['brands'][1], $a['memberships']['designer']]);
    expect(array_column(as_($a, 'admin')->getJson('/api/inbox')->assertOk()->json('data'), 'id'))->toEqualCanonicalizing([$one, $two])
        ->and(array_column(as_($a, 'designer')->getJson('/api/inbox')->json('data'), 'id'))->toBe([$one]);
    as_($a, 'designer')->getJson("/api/inbox/$two")->assertForbidden();
    as_($b, 'admin')->getJson("/api/inbox/$one")->assertNotFound();
    foreach (['client_viewer', 'client_approver'] as $role) {
        as_($a, $role)->getJson('/api/inbox')->assertForbidden();
        as_($a, $role)->getJson("/api/inbox/$one")->assertForbidden();
        as_($a, $role)->postJson("/api/inbox/$one/reply", ['body' => 'Hola'])->assertForbidden();
    }
});

it('INB-02 filtra por estado, tipo, marca y texto, y cuenta las abiertas', function () {
    $a = agency();
    $one = thread($a, 0);
    $two = thread($a, 1, 'direct_message', 'Quiero una cotización');
    $get = fn (string $q) => array_column(as_($a, 'admin')->getJson('/api/inbox?'.$q)->assertOk()->json('data'), 'id');
    expect($get('kind=direct_message'))->toBe([$two])->and($get('brand_id='.$a['brands'][0]))->toBe([$one])->and($get('q=cotiza'))->toBe([$two])->and($get('q=%25'))->toBe([]);
    as_($a, 'admin')->putJson("/api/inbox/$one", ['status' => 'closed'])->assertOk();
    expect($get('status=open'))->toBe([$two])->and($get('status=closed'))->toBe([$one]);
    as_($a, 'admin')->getJson('/api/inbox')->assertJsonPath('counts.open', 1)->assertJsonPath('counts.closed', 1);
});

it('INB-02 responder guarda el mensaje como DEMO, deja la conversación en espera y queda en la auditoría', function () {
    $a = agency();
    $id = thread($a);
    as_($a, 'designer')->postJson("/api/inbox/$id/reply", ['body' => '  '])->assertUnprocessable();
    as_($a, 'designer')->postJson("/api/inbox/$id/reply", ['body' => 'Sí, en toda Lima.'])->assertCreated()->assertJsonPath('demo', true);
    as_($a, 'designer')->getJson("/api/inbox/$id")->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('messages.1.body', 'Sí, en toda Lima.')
        ->assertJsonPath('messages.1.author', 'Persona designer');
    expect(row("SELECT count(*) AS n FROM audit_events WHERE action = 'inbox.replied' AND subject_id = ?", [$id])->n)->toBe(1);
});

it('INB-02 sin conector real la respuesta se rechaza y no se guarda nada', function () {
    $a = agency();
    $id = thread($a);
    config(['plannio.force_fake_connectors' => false]);
    as_($a, 'admin')->postJson("/api/inbox/$id/reply", ['body' => 'Hola'])->assertStatus(409);
    expect(row('SELECT count(*) AS n FROM inbox_messages WHERE thread_id = ?', [$id])->n)->toBe(1);
});

it('INB-03 asigna la conversación a alguien de la agencia y le avisa; no acepta clientes ni otras agencias', function () {
    $a = agency();
    $b = agency();
    $id = thread($a);
    as_($a, 'admin')->putJson("/api/inbox/$id", ['assigned_to' => $a['memberships']['designer']])->assertOk()->assertJsonPath('assigned_name', 'Persona designer');
    expect(row('SELECT count(*) AS n FROM notifications WHERE membership_id = ?', [$a['memberships']['designer']])->n)->toBe(1);
    as_($a, 'admin')->putJson("/api/inbox/$id", ['assigned_to' => $a['memberships']['client_viewer']])->assertUnprocessable();
    as_($a, 'admin')->putJson("/api/inbox/$id", ['assigned_to' => $b['memberships']['designer']])->assertUnprocessable();
    as_($a, 'admin')->putJson("/api/inbox/$id", ['assigned_to' => null])->assertOk()->assertJsonPath('assigned_to', null);
});

it('REP-01 el reporte suma solo las marcas de cada persona, compara con el periodo anterior y ordena las mejores publicaciones', function () {
    $a = agency();
    $metric = fn (int $brand, int $daysAgo, int $v) => row("INSERT INTO account_metrics_daily (tenant_id, social_account_id, metric_on, metric_code, value) VALUES (?,?,current_date - ?::int,'ig.reach',?) RETURNING value", [$a['tenant'], $a['accounts'][$brand], $daysAgo, $v]);
    $metric(0, 2, 100);
    $metric(0, 9, 50);
    $metric(1, 2, 1000);
    foreach ([['Poca', 5], ['Mucha', 90]] as [$caption, $v]) {
        $post = row("INSERT INTO external_posts (tenant_id, social_account_id, external_post_id, published_at, caption_excerpt) VALUES (?,?,?,now() - interval '2 days',?) RETURNING id", [$a['tenant'], $a['accounts'][0], $caption, $caption])->id;
        row("INSERT INTO post_metrics_daily (tenant_id, external_post_id, metric_on, metric_code, value) VALUES (?,?,current_date,'ig.post_reach',?) RETURNING value", [$a['tenant'], $post, $v]);
    }
    as_($a, 'client_viewer')->getJson('/api/reports/overview?days=7')->assertOk()->assertJsonPath('totals.reach', 100)->assertJsonPath('totals.reach_change', 100)
        ->assertJsonCount(1, 'brands')->assertJsonPath('top_posts.0.title', 'Mucha')->assertJsonPath('top_posts.1.reach', 5);
    as_($a, 'admin')->getJson('/api/reports/overview?days=7')->assertJsonPath('totals.reach', 1100)->assertJsonCount(2, 'brands');
    as_($a, 'admin')->getJson('/api/reports/overview?days=7&brand_id='.$a['brands'][1])->assertJsonPath('totals.reach', 1000)->assertJsonCount(1, 'brands');
    // El panel de la marca trae también el periodo anterior: con él se dibuja la comparación.
    expect(array_column(as_($a, 'admin')->getJson("/api/brands/{$a['brands'][0]}/metrics?days=7")->assertOk()->json('series'), 'value'))->toEqual([50, 100]);
    as_($a, 'client_viewer')->getJson('/api/reports/overview?days=7&brand_id='.$a['brands'][1])->assertForbidden();
    as_($a, 'admin')->getJson('/api/reports/overview?days=5')->assertUnprocessable();
});

it('CRE-06 la campaña muestra su avance y se edita con permiso; otra agencia no la encuentra', function () {
    $a = agency();
    $b = agency();
    $id = as_($a, 'designer')->postJson('/api/campaigns', ['brand_id' => $a['brands'][0], 'name' => 'Navidad', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'])->json('id');
    $post = draft($a, 0, 'designer', ['campaign_id' => $id]);
    as_($a, 'designer')->postJson("/api/content/$post/schedule")->assertOk();
    draft($a, 0, 'designer', ['campaign_id' => $id]);
    as_($a, 'designer')->getJson('/api/campaigns')->assertJsonPath('data.0.items', 2)->assertJsonPath('data.0.scheduled', 1)->assertJsonPath('data.0.published', 0);
    $body = ['name' => 'Navidad 2026', 'objective' => 'Vender canastas', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-26', 'color' => '#112233', 'status' => 'finished'];
    as_($a, 'designer')->putJson("/api/campaigns/$id", $body)->assertOk()->assertJsonPath('name', 'Navidad 2026')->assertJsonPath('status', 'finished');
    as_($a, 'designer')->putJson("/api/campaigns/$id", ['ends_on' => '2026-11-01'] + $body)->assertUnprocessable();
    as_($a, 'client_approver')->putJson("/api/campaigns/$id", $body)->assertForbidden();
    as_($b, 'admin')->putJson("/api/campaigns/$id", $body)->assertNotFound();
});

it('MED-02 la biblioteca dice en cuántas publicaciones se usa cada archivo y la aprobación trae su diseño', function () {
    Storage::fake('local');
    $a = agency();
    $m = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => UploadedFile::fake()->image('f.png', 20, 20)], ['Accept' => 'application/json'])->json('id');
    $id = draft($a, 0, 'designer', ['media_asset_ids' => [$m]]);
    as_($a, 'designer')->getJson('/api/media')->assertJsonPath('data.0.used_in', 1);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_approver')->getJson('/api/approvals')->assertOk()->assertJsonPath('data.0.media.0.id', $m);
});

it('INB-02 los datos de ejemplo de la bandeja se agregan una sola vez', function () {
    Storage::fake((string) config('filesystems.default'));
    $n = fn () => row('SELECT (SELECT count(*) FROM inbox_threads) AS t, (SELECT count(*) FROM inbox_messages) AS m, (SELECT count(*) FROM media_assets) AS f');
    (new DemoModulesSeeder)->run();
    $once = $n();
    (new DemoModulesSeeder)->run();
    expect($n())->toEqual($once)->and($once->t)->toBeGreaterThan(5);
    TenantContext::run(Database\Seeders\DemoSeeder::TENANT, fn () => expect(DB::selectOne("SELECT count(*) AS n FROM inbox_messages WHERE direction = 'out' AND sent_by IS NULL")->n)->toBe(0));
});

it('USR-02 la lista del equipo dice quién recibe los reportes de cada marca, para no perderlo al editar permisos', function () {
    $a = agency();
    $id = $a['memberships']['client_viewer'];
    $body = ['brands' => [['brand_id' => $a['brands'][0], 'access' => 'view', 'receives_reports' => true]]];
    as_($a, 'admin')->putJson("/api/team/$id", $body)->assertOk();
    $person = collect(as_($a, 'admin')->getJson('/api/team')->assertOk()->json('people'))->firstWhere('membership_id', $id);
    expect($person['brands'])->toBe($body['brands']);
});
