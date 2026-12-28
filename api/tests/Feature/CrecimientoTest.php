<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const BROWSER = 'Mozilla/5.0 (Windows NT 10.0) Chrome/130';

function smartlink(array $a, array $extra = [], string $as = 'designer'): array
{
    return as_($a, $as)->postJson('/api/smartlinks', $extra + ['brand_id' => $a['brands'][0], 'title' => 'Carta de verano', 'mode' => 'page', 'status' => 'published',
        'buttons' => [['label' => 'Ver la carta', 'url' => 'https://cafe.example/carta'], ['label' => 'Escríbenos', 'url' => 'mailto:hola@cafe.example']]])->assertCreated()->json();
}

it('CRE-03 SmartLinks: crear, abrir, contar clics reales, editar y desactivar', function () {
    $a = agency();
    $s = smartlink($a, ['utm' => true]);
    app('auth')->forgetGuards();
    $this->flushSession();
    $p = $this->getJson("/api/public/l/{$s['slug']}")->assertOk()->assertJsonPath('title', 'Carta de verano');
    $b = $p->json('buttons.0.id');
    $h = ['User-Agent' => BROWSER, 'Referer' => 'https://www.instagram.com/'];
    $this->post("/api/public/l/{$s['slug']}/view", [], $h)->assertNoContent();
    $this->get("/api/public/l/{$s['slug']}/go/$b", $h)->assertRedirect('https://cafe.example/carta?utm_source=plannio&utm_medium=smartlink&utm_campaign='.$s['slug']);
    $this->get("/api/public/l/{$s['slug']}/go/$b", ['User-Agent' => 'facebookexternalhit/1.1'])->assertRedirect();      // un robot no cuenta como clic
    $d = as_($a, 'designer')->getJson("/api/smartlinks/{$s['id']}")->assertOk();
    expect($d->json('totals'))->toBe(['views' => 1, 'clicks' => 1, 'visitors' => 1])->and($d->json('items.0.clicks'))->toBe(1)->and($d->json('referrers.0.source'))->toBe('www.instagram.com')->and(end($d->json()['series'])['clicks'])->toBe(1);
    // Quitar un botón conserva sus clics.
    as_($a, 'designer')->putJson("/api/smartlinks/{$s['id']}", ['title' => 'Carta', 'mode' => 'page', 'status' => 'published', 'buttons' => [['label' => 'Nueva', 'url' => 'https://cafe.example/nueva']]])->assertOk();
    expect(as_($a, 'designer')->getJson("/api/smartlinks/{$s['id']}")->json('totals.clicks'))->toBe(1);
    as_($a, 'designer')->postJson("/api/smartlinks/{$s['id']}/status", ['active' => false])->assertOk();
    $this->getJson("/api/public/l/{$s['slug']}")->assertNotFound();
    as_($a, 'designer')->deleteJson("/api/smartlinks/{$s['id']}")->assertOk();
    expect(row('SELECT count(*) AS n FROM smartlink_events WHERE smartlink_id = ?', [$s['id']])->n)->toBe(2);
});

it('CRE-03 SmartLinks: solo destinos seguros, dirección única y acceso por agencia y rol', function () {
    $a = agency();
    $b = agency();
    $s = smartlink($a, ['slug' => 'promo-'.strtolower(uniqid())]);
    $body = ['brand_id' => $b['brands'][0], 'title' => 'Otra', 'mode' => 'redirect', 'status' => 'published', 'buttons' => [['label' => 'Ir', 'url' => 'https://x.example/a']]];
    as_($b, 'admin')->postJson('/api/smartlinks', ['slug' => $s['slug']] + $body)->assertStatus(422);
    foreach (['javascript:alert(1)', 'http://sin-cifrar.example', 'data:text/html,x'] as $bad) {
        as_($b, 'admin')->postJson('/api/smartlinks', ['buttons' => [['label' => 'x', 'url' => $bad]]] + $body)->assertStatus(422);
    }
    as_($b, 'admin')->getJson("/api/smartlinks/{$s['id']}")->assertNotFound();
    as_($a, 'client_viewer')->getJson('/api/smartlinks')->assertForbidden();
    as_($a, 'client_approver')->postJson('/api/smartlinks', ['brand_id' => $a['brands'][0]] + $body)->assertForbidden();
});

it('CRE-05 hashtags: frecuencia, combinaciones y resultados solo con datos suficientes', function () {
    $a = agency();
    foreach ([['Hoy #Café #lima', 100], ['#café y #Lima', 200], ['Rico #café no, #café', 300], ['Solo #lima', 10]] as $i => [$text, $n]) {
        $p = row("INSERT INTO external_posts (tenant_id, social_account_id, external_post_id, published_at, caption_excerpt) VALUES (?,?,?,now() - interval '3 days',?) RETURNING id", [$a['tenant'], $a['accounts'][0], "h$i", $text])->id;
        row("INSERT INTO post_metrics_daily (tenant_id, external_post_id, metric_on, metric_code, value) VALUES (?,?,current_date,'ig.post_interactions',?) RETURNING value", [$a['tenant'], $p, $n]);
    }
    draft($a, 0, 'designer', ['base_text' => 'Nuevo #brunch #café']);
    $r = as_($a, 'analyst')->getJson('/api/hashtags?brand_id='.$a['brands'][0])->assertOk()->assertJsonPath('posts', 4);
    $t = collect($r->json('data'))->keyBy(fn ($x) => mb_strtolower($x['tag']));
    expect($t['#café'])->toMatchArray(['uses' => 3, 'planned' => 1, 'enough_data' => true])->and((float) $t['#café']['avg_interactions'])->toBe(200.0)
        ->and($t['#brunch'])->toMatchArray(['uses' => 0, 'planned' => 1, 'enough_data' => false, 'avg_interactions' => null]);
    expect($r->json('groups.0.uses'))->toBe(2);
    as_($a, 'client_viewer')->getJson('/api/hashtags?brand_id='.$a['brands'][0])->assertForbidden();
    as_($a, 'designer')->postJson("/api/brands/{$a['brands'][0]}/hashtag-sets", ['name' => 'Base', 'tags' => ['#café', '#lima']])->assertSuccessful();
    $c = as_($a, 'analyst')->getJson('/api/hashtags?brand_id='.$a['brands'][0])->json('collections.0');
    expect($c['tags'])->toBe(['#café', '#lima']);
    as_($a, 'designer')->putJson("/api/hashtag-sets/{$c['id']}", ['name' => 'Base 2', 'tags' => ['#café']])->assertOk();
    as_($a, 'designer')->deleteJson("/api/hashtag-sets/{$c['id']}")->assertOk();
});

it('CRE-01 competidores: carga manual marcada como tal y datos oficiales de Instagram cuando hay una cuenta autorizada', function () {
    live();
    $a = agency();
    $b = $a['brands'][0];
    $add = fn (string $p, string $h) => as_($a, 'designer')->postJson('/api/competitors', ['brand_id' => $b, 'platform_code' => $p, 'handle' => $h]);
    $tt = $add('tiktok', 'https://www.tiktok.com/@rival.cafe?lang=es')->assertCreated()->json('id');
    $add('tiktok', '@rival.cafe')->assertStatus(422);
    $add('instagram', 'https://www.tiktok.com/@x1')->assertStatus(422);
    as_($a, 'designer')->postJson("/api/competitors/$tt/metrics", ['day' => now()->subDays(20)->toDateString(), 'followers' => 1000])->assertCreated();
    as_($a, 'designer')->postJson("/api/competitors/$tt/metrics", ['day' => now()->toDateString(), 'followers' => 1100])->assertCreated();
    as_($a, 'designer')->postJson("/api/competitors/$tt/notes", ['body' => 'Lanzaron delivery'])->assertCreated();
    $r = as_($a, 'analyst')->getJson("/api/competitors?brand_id=$b")->assertOk()->json('data.0');
    expect($r)->toMatchArray(['handle' => 'rival.cafe', 'followers' => 1100, 'source' => 'manual', 'growth' => 10, 'notes' => 1, 'api_available' => false]);

    authorize_account($a, $a['accounts'][0], 'instagram');
    Http::fake(['graph.facebook.com/*' => Http::response(['business_discovery' => ['id' => '55', 'name' => 'Rival', 'username' => 'rival', 'followers_count' => 5000, 'media_count' => 80,
        'media' => ['data' => [['id' => 'm1', 'permalink' => 'https://www.instagram.com/p/m1/', 'media_type' => 'IMAGE', 'timestamp' => now()->subDays(2)->toIso8601String(), 'like_count' => 40, 'comments_count' => 2]]]]])]);
    $ig = $add('instagram', '@rival')->assertCreated()->assertJsonPath('message', null)->json('id');
    $d = as_($a, 'analyst')->getJson("/api/competitors/$ig")->assertOk();
    expect($d->json('metrics.0'))->toMatchArray(['followers' => 5000, 'interactions' => 42, 'source' => 'api'])->and($d->json('posts.0.interactions'))->toBe(42);
    as_(agency(), 'admin')->getJson("/api/competitors/$ig")->assertNotFound();
});

function ad_account(array $a, bool $real = true): array
{
    $sa = row("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, status) VALUES (?, ?, 'meta_ads', ?, 'Cuenta publicitaria', 'connected') RETURNING id", [$a['tenant'], $a['brands'][0], 'act_'.uniqid()])->id;
    if ($real) {
        authorize_account($a, $sa, 'meta_ads');
    }
    $ad = row("INSERT INTO ad_accounts (tenant_id, brand_id, social_account_id, external_id, name, currency) VALUES (?,?,?,?,'Cuenta publicitaria','PEN') RETURNING id", [$a['tenant'], $a['brands'][0], $sa, 'act_'.uniqid()])->id;

    return [$sa, $ad];
}

it('ADS-01/02 crea en pausa, cambia el presupuesto y activa por la API oficial; cada acción queda registrada', function () {
    live();
    $a = agency();
    [, $ad] = ad_account($a);
    Http::fake(['graph.facebook.com/v26.0/*/campaigns' => Http::response(['id' => '777']), 'graph.facebook.com/v26.0/777' => Http::sequence()->push(['success' => true])->push(['success' => true])->push(['error' => ['message' => 'Account disabled', 'code' => 100]], 400)]);
    as_($a, 'designer')->postJson("/api/ads/accounts/$ad/campaigns", ['name' => 'Verano', 'objective' => 'OUTCOME_TRAFFIC', 'daily_budget' => 25])->assertForbidden();
    as_($a, 'admin')->postJson("/api/ads/accounts/$ad/campaigns", ['name' => 'Verano', 'objective' => 'OUTCOME_TRAFFIC', 'daily_budget' => 25])->assertCreated();
    Http::assertSent(fn ($q) => $q['status'] === 'PAUSED' && (int) $q['daily_budget'] === 2500);
    $c = as_($a, 'admin')->getJson('/api/ads/meta_ads')->assertOk()->json('campaigns.0');
    expect($c)->toMatchArray(['name' => 'Verano', 'status' => 'PAUSED', 'spend' => 0])->and((float) $c['daily_budget'])->toBe(25.0);
    as_($a, 'admin')->putJson("/api/ads/campaigns/{$c['id']}", ['daily_budget' => 40])->assertOk();
    as_($a, 'admin')->putJson("/api/ads/campaigns/{$c['id']}", ['active' => true])->assertOk();
    // Si la plataforma lo rechaza, Plannio no cambia el estado.
    as_($a, 'admin')->putJson("/api/ads/campaigns/{$c['id']}", ['active' => false])->assertStatus(422)->assertJsonPath('code', 'platform_error');
    expect(row('SELECT status FROM ad_campaigns WHERE id = ?', [$c['id']])->status)->toBe('ACTIVE');
    expect(array_column(DB::connection('platform')->select('SELECT outcome FROM ad_actions WHERE ad_account_id = ? ORDER BY acted_at', [$ad]), 'outcome'))->toBe(['success', 'success', 'success', 'error']);
    as_($a, 'client_viewer')->putJson("/api/ads/campaigns/{$c['id']}", ['active' => true])->assertForbidden();
});

it('ADS-01 una cuenta de ejemplo o un plan de solo lectura no operan campañas', function () {
    live();
    $a = agency();
    [, $sample] = ad_account($a, false);
    $body = ['name' => 'Verano', 'objective' => 'OUTCOME_TRAFFIC', 'daily_budget' => 25];
    expect(as_($a, 'admin')->postJson("/api/ads/accounts/$sample/campaigns", $body)->assertStatus(422)->json('message'))->toContain('cuenta de ejemplo');
    as_($a, 'admin')->getJson('/api/ads/meta_ads')->assertJsonPath('demo_data', true)->assertJsonPath('accounts.0.can_operate', false);
    $i = agency('inicial');
    [, $ad] = ad_account($i);
    expect(as_($i, 'admin')->postJson("/api/ads/accounts/$ad/campaigns", $body)->assertStatus(422)->json('message'))->toContain('Tu plan');
});
