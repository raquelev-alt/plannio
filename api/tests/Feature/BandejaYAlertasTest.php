<?php

use App\Integrations\ConnectorRegistry;
use App\Integrations\IntegrationSettings;
use App\Support\TokenVault;
use App\Sync\Jobs\EvaluateAlertsJob;
use App\Sync\Jobs\SyncInboxJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
 | Contrato con las APIs oficiales según su documentación: qué se pide y cómo se entiende la respuesta.
 | NO son una verificación contra las redes reales.
 */
function sync_inbox(array $a, string $account): void
{
    (new SyncInboxJob($a['tenant'], $account))->handle(app(ConnectorRegistry::class), app(TokenVault::class), app(IntegrationSettings::class));
}

function real_account(array $a, string $platform, string $external, ?array $scopes = null): string
{
    $id = row("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, status, connected_at) VALUES (?,?,?,?,'Cuenta real','connected',now()) RETURNING id", [$a['tenant'], $a['brands'][0], $platform, $external])->id;
    authorize_account($a, $id, $platform, $scopes);

    return $id;
}

it('INB-01 trae comentarios de Facebook con sus respuestas, no los duplica, avisa de los nuevos y publica la respuesta', function () {
    live();
    $a = agency();
    $id = real_account($a, 'facebook', '111');
    $c = fn (string $i, string $from, string $text, string $at, array $re = []) => ['id' => $i, 'message' => $text, 'from' => ['id' => $from, 'name' => $from === '111' ? 'Café Uno' : 'Rosa'], 'created_time' => $at, 'comments' => ['data' => $re]];
    $one = ['id' => '111_1', 'permalink_url' => 'https://www.facebook.com/111_1', 'comments' => ['data' => [$c('c1', '900', '¿Abren el lunes?', '2026-12-20T10:00:00+0000'),
        $c('c2', '901', 'Me encantó', '2026-12-20T09:00:00+0000', [$c('r1', '111', '¡Gracias!', '2026-12-20T11:00:00+0000')]), $c('c3', '111', 'Comentario de la propia página', '2026-12-20T08:00:00+0000')]]];
    $two = $one;
    $two['comments']['data'][] = $c('c4', '902', '¿Precio?', '2026-12-21T10:00:00+0000');
    Http::fake(['graph.facebook.com/v26.0/111/published_posts*' => Http::sequence()->push(['data' => [$one]])->push(['data' => [$one]])->push(['data' => [$two]]),
        'graph.facebook.com/v26.0/c1/comments' => Http::response(['id' => 'r9'])]);
    sync_inbox($a, $id);
    sync_inbox($a, $id);
    $list = as_($a, 'admin')->getJson('/api/inbox')->assertOk()->assertJsonPath('counts.open', 1)->assertJsonPath('counts.pending', 1)->json('data');
    expect($list)->toHaveCount(2)->and(row("SELECT count(*) AS n FROM notifications WHERE kind = 'inbox_message' AND tenant_id = ?", [$a['tenant']])->n)->toBe(0);
    sync_inbox($a, $id);
    expect(row("SELECT count(*) AS n FROM notifications WHERE kind = 'inbox_message' AND tenant_id = ? AND membership_id = ?", [$a['tenant'], $a['memberships']['admin']])->n)->toBe(1);

    $th = collect($list)->firstWhere('status', 'open')['id'];
    as_($a, 'designer')->getJson("/api/inbox/$th")->assertOk()->assertJsonPath('reply_blocker', null)->assertJsonPath('messages.0.body', '¿Abren el lunes?')->assertJsonPath('contact_name', 'Rosa');
    as_($a, 'designer')->postJson("/api/inbox/$th/reply", ['body' => 'Sí, de 8 a 6.'])->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('demo', false);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/c1/comments') && $r['message'] === 'Sí, de 8 a 6.' && $r->hasHeader('Authorization', 'Bearer token-de-la-red'));
    expect(row("SELECT external_id FROM inbox_messages WHERE thread_id = ? AND direction = 'out'", [$th])->external_id)->toBe('r9');
});

it('INB-01 si la red rechaza la respuesta no se guarda, y sin permiso o con una cuenta de ejemplo se explica por qué', function () {
    live();
    $a = agency();
    $id = real_account($a, 'instagram', '999');
    Http::fake(['graph.facebook.com/v26.0/999/media*' => Http::response(['data' => [['id' => 'm1', 'permalink' => 'https://www.instagram.com/p/x/', 'comments' => ['data' => [
        ['id' => 'i1', 'text' => 'Hola', 'username' => 'rosa', 'timestamp' => '2026-12-20T10:00:00+0000', 'from' => ['id' => '5', 'username' => 'rosa']]]]]]]),
        'graph.facebook.com/v26.0/i1/replies' => Http::response(['error' => ['message' => 'Comments are disabled', 'code' => 100]], 400)]);
    sync_inbox($a, $id);
    $th = as_($a, 'admin')->getJson('/api/inbox')->assertJsonPath('data.0.contact_name', '@rosa')->json('data.0.id');
    as_($a, 'admin')->postJson("/api/inbox/$th/reply", ['body' => 'Hola'])->assertStatus(502);
    expect(row("SELECT count(*) AS n FROM inbox_messages WHERE thread_id = ? AND direction = 'out'", [$th])->n)->toBe(0);

    authorize_account($a, $id, 'instagram', ['instagram_basic']);
    expect(as_($a, 'admin')->getJson("/api/inbox/$th")->json('reply_blocker'))->toContain('Falta el permiso');
    sync_inbox($a, $id);
    Http::assertSentCount(2);                                      // sin permiso no se vuelve a llamar a la red
    $sample = thread($a, 1);
    expect(as_($a, 'admin')->getJson("/api/inbox/$sample")->json('reply_blocker'))->toContain('ejemplo');
});

it('INB-01 lee comentarios de YouTube y reseñas de Google Business, y las responde por su API', function () {
    live();
    $a = agency();
    $yt = real_account($a, 'youtube', 'UC1');
    $gb = real_account($a, 'google_business', 'accounts/1/locations/2');
    $s = fn (string $ch, string $t, string $at) => ['authorChannelId' => ['value' => $ch], 'authorDisplayName' => 'Persona '.$ch, 'textOriginal' => $t, 'publishedAt' => $at];
    Http::fake(['www.googleapis.com/youtube/v3/commentThreads*' => Http::response(['items' => [['snippet' => ['videoId' => 'v1', 'topLevelComment' => ['id' => 'y1', 'snippet' => $s('UC9', 'Buen video', '2026-12-20T10:00:00Z')]]]]]),
        'www.googleapis.com/youtube/v3/comments?part=snippet' => Http::response(['id' => 'y1.r1']),
        'mybusiness.googleapis.com/v4/accounts/1/locations/2/reviews?*' => Http::response(['reviews' => [['name' => 'accounts/1/locations/2/reviews/z', 'reviewId' => 'z', 'reviewer' => ['displayName' => 'Luis'], 'starRating' => 'TWO', 'comment' => 'Demoraron', 'createTime' => '2026-12-19T10:00:00Z', 'updateTime' => '2026-12-19T10:00:00Z']]]),
        'mybusiness.googleapis.com/v4/accounts/1/locations/2/reviews/z/reply' => Http::response(['comment' => 'Lo sentimos'])]);
    sync_inbox($a, $yt);
    sync_inbox($a, $gb);
    $rows = collect(as_($a, 'admin')->getJson('/api/inbox')->json('data'));
    expect($rows->firstWhere('kind', 'review'))->toMatchArray(['rating' => 2, 'contact_name' => 'Luis'])->and($rows->firstWhere('kind', 'comment')['permalink'])->toContain('watch?v=v1&lc=y1');
    foreach ($rows as $r) {
        as_($a, 'admin')->postJson("/api/inbox/{$r['id']}/reply", ['body' => 'Lo sentimos'])->assertCreated();
    }
    Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r['comment'] === 'Lo sentimos');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['snippet'] === ['parentId' => 'y1', 'textOriginal' => 'Lo sentimos']);
});

it('ALE-01 abre alertas solo con cuentas reales, no las repite, las cierra al resolverse y respeta las reglas apagadas', function () {
    live();
    $a = agency();
    metrics($a);                                                   // cuenta de ejemplo: nunca genera alertas
    $id = real_account($a, 'instagram', '999');
    row("INSERT INTO account_metrics_daily (tenant_id, social_account_id, metric_on, metric_code, value) SELECT ?, ?, current_date - d, 'ig.reach', CASE WHEN d > 7 THEN 1000 ELSE 300 END FROM generate_series(1, 14) d RETURNING value", [$a['tenant'], $id]);
    DB::connection('platform')->update("UPDATE social_accounts SET status = 'expired' WHERE id = ?", [$id]);
    $run = fn () => (new EvaluateAlertsJob($a['tenant']))->handle();
    $open = fn () => collect(DB::connection('platform')->select('SELECT kind, title, detail FROM alerts WHERE tenant_id = ? AND resolved_at IS NULL ORDER BY kind', [$a['tenant']]))->reject(fn ($x) => $x->kind === 'commercial_date')->values();
    $run();
    $run();
    expect($open()->pluck('kind')->all())->toBe(['connection_expiring', 'reach_drop'])->and($open()[1]->detail)->toContain('70%');
    expect(row("SELECT count(*) AS n FROM notifications WHERE kind = 'alert' AND title LIKE 'Bajó%' AND membership_id = ?", [$a['memberships']['owner']])->n)->toBe(1);

    DB::connection('platform')->update("UPDATE social_accounts SET status = 'connected' WHERE id = ?", [$id]);
    $run();
    expect($open()->pluck('kind')->all())->toBe(['reach_drop']);
    $al = row("SELECT id FROM alerts WHERE tenant_id = ? AND kind = 'reach_drop'", [$a['tenant']])->id;
    as_($a, 'designer')->putJson("/api/alerts/$al/dismiss")->assertForbidden();
    as_($a, 'analyst')->putJson("/api/alerts/$al/dismiss")->assertOk();
    $run();
    expect($open()->all())->toBe([]);                               // cerrada a mano: no se vuelve a abrir enseguida
});
