<?php

use App\Publishing\Jobs\DispatchDuePublicationsJob;
use App\Publishing\Jobs\PublishVariantJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/** Deja una publicación programada cuya hora ya llegó. Devuelve [publicación, variante]. */
function due(array $a, string $ago = '1 minute'): array
{
    $id = draft($a);
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertOk();
    $v = row('SELECT id FROM content_variants WHERE content_item_id = ?', [$id])->id;
    DB::connection('platform')->update('UPDATE content_variants SET scheduled_at = now() - ?::interval WHERE id = ?', [$ago, $v]);

    return [$id, $v];
}

function second_account(array $a, string $platform = 'facebook', int $brand = 0): string
{
    return row("INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, status) VALUES (?, ?, ?, ?, 'Segunda cuenta', 'connected') RETURNING id",
        [$a['tenant'], $a['brands'][$brand], $platform, $platform.'-'.uniqid()])->id;
}

it('APR-01 editar un borrador ya aprobado sin fecha anula la aprobación', function () {
    $a = agency();
    $id = draft($a, 0, 'designer', ['approval_required' => true, 'variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'feed']]]);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_approver')->postJson("/api/content/$id/approve")->assertOk()->assertJsonPath('status', 'draft');
    $v = as_($a, 'designer')->getJson("/api/content/$id")->json('lock_version');
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Otro contenido', 'base_text' => 'Texto que el cliente no vio', 'approval_required' => true, 'lock_version' => $v,
        'variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'feed', 'scheduled_at' => now()->addDay()->toIso8601String()]]])->assertOk();
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertStatus(422)->assertJsonPath('message', 'Esta publicación necesita la aprobación del cliente antes de programarse.');
    // La decisión anterior del cliente queda en el historial.
    expect(row("SELECT count(*) AS n FROM approval_requests WHERE content_item_id = ? AND status = 'approved'", [$id])->n)->toBe(1);
});

it('APR-01 quien no aprueba contenido no puede quitar la aprobación después de haberla pedido', function () {
    $a = agency();
    $id = draft($a, 0, 'designer', ['approval_required' => true]);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_approver')->postJson("/api/content/$id/request-changes", ['comment' => 'Cambien la foto'])->assertOk();
    $v = as_($a, 'designer')->getJson("/api/content/$id")->json('lock_version');
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Sin aprobación', 'approval_required' => false, 'lock_version' => $v])->assertStatus(422);
    as_($a, 'admin')->putJson("/api/content/$id", ['title' => 'Sin aprobación', 'approval_required' => false, 'lock_version' => $v])->assertOk()->assertJsonPath('approval_required', false);
});

it('PUB-07 si la base falla después de publicar, no se publica dos veces y se pide revisar', function () {
    $a = agency();
    withTokens($a);
    [$id, $variant] = due($a);
    $fail = true;
    DB::listen(function ($q) use (&$fail) {
        if ($fail && str_contains($q->sql, 'INSERT INTO publish_attempts')) {
            $fail = false;
            throw new RuntimeException('La base se cayó justo después de publicar');
        }
    });
    try {
        PublishVariantJob::dispatchSync($a['tenant'], $variant);
    } catch (Throwable) {
    }
    expect(row('SELECT status FROM content_variants WHERE id = ?', [$variant])->status)->toBe('publishing');
    // Otra ejecución no la vuelve a tomar.
    PublishVariantJob::dispatchSync($a['tenant'], $variant);
    expect(row('SELECT count(*) AS n FROM publish_attempts WHERE content_variant_id = ?', [$variant])->n)->toBe(0);
    // Pasado el tiempo máximo, queda como fallida con una explicación, sin reintento automático.
    config(['plannio.publishing.stuck_after_minutes' => 0]);
    (new DispatchDuePublicationsJob)->handle();
    $v = row('SELECT status, next_retry_at, last_error FROM content_variants WHERE id = ?', [$variant]);
    expect($v->status)->toBe('failed')->and($v->next_retry_at)->toBeNull()->and($v->last_error)->toContain('No pudimos confirmar');
    expect(row('SELECT status FROM content_items WHERE id = ?', [$id])->status)->toBe('failed');
});

it('PUB-07 no publica contenido de agencias suspendidas ni de marcas archivadas o eliminado', function () {
    $a = agency();
    withTokens($a);
    [, $v1] = due($a);
    Queue::fake();
    $pushed = fn () => Queue::pushed(PublishVariantJob::class, fn ($j) => $j->tenantId === $a['tenant'])->count();
    DB::connection('platform')->update("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$a['tenant']]);
    (new DispatchDuePublicationsJob)->handle();
    expect($pushed())->toBe(0);
    DB::connection('platform')->update("UPDATE tenants SET status = 'active' WHERE id = ?", [$a['tenant']]);
    DB::connection('platform')->update("UPDATE brands SET status = 'archived' WHERE id = ?", [$a['brands'][0]]);
    (new DispatchDuePublicationsJob)->handle();
    expect($pushed())->toBe(0);
    // Aunque el trabajo ya estuviera en la cola, tampoco publica.
    app()->call([new PublishVariantJob($a['tenant'], $v1), 'handle']);
    expect(row('SELECT status FROM content_variants WHERE id = ?', [$v1])->status)->toBe('scheduled');
    DB::connection('platform')->update("UPDATE brands SET status = 'active' WHERE id = ?", [$a['brands'][0]]);
    (new DispatchDuePublicationsJob)->handle();
    expect($pushed())->toBe(1);
});

it('PUB-07 una publicación vencida hace más de un día no sale sola al reactivar la agencia', function () {
    $a = agency();
    withTokens($a);
    [$id, $v] = due($a, '3 days');
    (new DispatchDuePublicationsJob)->handle();
    expect(row('SELECT status, last_error FROM content_variants WHERE id = ?', [$v]))->status->toBe('failed')->last_error->toContain('reprográmala')
        ->and(row('SELECT status FROM content_items WHERE id = ?', [$id])->status)->toBe('failed');
});

it('PUB-07 el tope diario de la red espera a que se renueve el cupo sin gastar intentos', function () {
    $a = agency();
    withTokens($a);
    DB::connection('platform')->update("UPDATE platform_integrations SET account_daily_publish_limit = 1 WHERE platform_code = 'instagram'");
    try {
        [, $v1] = due($a);
        [, $v2] = due($a);
        PublishVariantJob::dispatchSync($a['tenant'], $v1);
        PublishVariantJob::dispatchSync($a['tenant'], $v2);
    } finally {
        DB::connection('platform')->update("UPDATE platform_integrations SET account_daily_publish_limit = NULL WHERE platform_code = 'instagram'");
    }
    expect(row('SELECT status FROM content_variants WHERE id = ?', [$v1])->status)->toBe('published');
    $w = row("SELECT status, attempts, next_retry_at >= date_trunc('day', now() AT TIME ZONE 'UTC') AT TIME ZONE 'UTC' + interval '1 day' AS manana FROM content_variants WHERE id = ?", [$v2]);
    expect($w->status)->toBe('retrying')->and($w->attempts)->toBe(0)->and($w->manana)->toBeTrue();
});

it('PUB-07 Horizon atiende la cola de publicación en producción, staging y local', function () {
    foreach (['production', 'staging', 'local'] as $env) {
        expect(config("horizon.environments.$env"))->not->toBeNull();
    }
    $queues = collect(config('horizon.defaults'))->flatMap(fn ($s) => $s['queue'])->all();
    expect($queues)->toContain('publishing')->toContain('default');
    $timeout = collect(config('horizon.defaults'))->max('timeout');
    expect((new PublishVariantJob('x', 'y'))->timeout)->toBeLessThan($timeout)->and($timeout)->toBeLessThan(config('queue.connections.redis.retry_after'));
});

it('PUB-04 mover conserva la hora propia de cada red', function () {
    $a = agency();
    $fb = second_account($a);
    $t = now()->addDays(2)->startOfHour();
    $id = draft($a, 0, 'designer', ['variants' => [
        ['social_account_id' => $a['accounts'][0], 'format' => 'feed', 'scheduled_at' => $t->toIso8601String()],
        ['social_account_id' => $fb, 'format' => 'feed', 'scheduled_at' => $t->copy()->addHours(3)->toIso8601String()],
    ]]);
    as_($a, 'designer')->postJson("/api/content/$id/move", ['scheduled_at' => $t->copy()->addDays(5)->toIso8601String()])->assertOk();
    $by = collect(as_($a, 'designer')->getJson("/api/content/$id")->json('variants'))->mapWithKeys(fn ($v) => [$v['platform_code'] => strtotime($v['scheduled_at'])]);
    expect($by['instagram'])->toBe($t->copy()->addDays(5)->timestamp)->and($by['facebook'])->toBe($t->copy()->addDays(5)->addHours(3)->timestamp);
});

it('PUB-04 mover avisa a quien estaba editando la versión anterior', function () {
    $a = agency();
    $id = draft($a);
    $v = as_($a, 'designer')->getJson("/api/content/$id")->json('lock_version');
    as_($a, 'admin')->postJson("/api/content/$id/move", ['scheduled_at' => now()->addDays(6)->toIso8601String()])->assertOk();
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Edición vieja', 'lock_version' => $v])->assertStatus(409);
});

it('PUB-06 deshacer una cancelación o eliminación devuelve la aprobación pendiente', function (string $verb, string $url) {
    $a = agency();
    $id = draft($a);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'admin')->json($verb, str_replace('{id}', $id, $url))->assertOk();
    as_($a, 'admin')->postJson("/api/content/$id/restore")->assertOk()->assertJsonPath('status', 'pending_approval');
    as_($a, 'client_approver')->postJson("/api/content/$id/approve")->assertOk();
})->with([['POST', '/api/content/{id}/cancel'], ['DELETE', '/api/content/{id}']]);

it('PUB-06 deshacer cuando la fecha ya pasó la deja como borrador', function () {
    $a = agency();
    [$id] = due($a);
    as_($a, 'designer')->postJson("/api/content/$id/cancel")->assertOk();
    as_($a, 'designer')->postJson("/api/content/$id/restore")->assertOk()->assertJsonPath('status', 'draft');
});

it('PUB-06 solo quien puede eliminar deshace una eliminación', function () {
    $a = agency();
    $id = draft($a);
    as_($a, 'admin')->deleteJson("/api/content/$id")->assertOk();
    as_($a, 'designer')->postJson("/api/content/$id/restore")->assertForbidden();
});

it('PUB-06 duplicar crea un borrador 7 días después con el texto por red y los archivos', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $a = agency();
    $m = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => Illuminate\Http\UploadedFile::fake()->image('f.png', 20, 20)], ['Accept' => 'application/json'])->json('id');
    $t = now()->addDays(2)->startOfHour();
    $id = draft($a, 0, 'designer', ['media_asset_ids' => [$m], 'variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'reel', 'text_override' => 'Solo Instagram', 'scheduled_at' => $t->toIso8601String()]]]);
    $copy = as_($a, 'designer')->postJson("/api/content/$id/duplicate")->assertCreated()->json('ids.0');
    $r = as_($a, 'designer')->getJson("/api/content/$copy")->assertJsonPath('title', 'Publicación de prueba (copia)')->assertJsonPath('status', 'draft')
        ->assertJsonPath('variants.0.text_override', 'Solo Instagram')->assertJsonPath('variants.0.format', 'reel')->assertJsonPath('media.0.id', $m);
    expect(strtotime($r->json('variants.0.scheduled_at')))->toBe($t->copy()->addDays(7)->timestamp);
});

it('EQP-05 copiar a otra marca conserva fecha y texto y avisa qué redes no están conectadas', function () {
    $a = agency();
    $fb = second_account($a);
    $t = now()->addDays(2)->startOfHour();
    $id = draft($a, 0, 'designer', ['variants' => [
        ['social_account_id' => $a['accounts'][0], 'format' => 'feed', 'text_override' => 'Texto IG', 'scheduled_at' => $t->toIso8601String()],
        ['social_account_id' => $fb, 'format' => 'feed', 'scheduled_at' => $t->toIso8601String()],
    ]]);
    $r = as_($a, 'designer')->postJson("/api/content/$id/duplicate", ['brand_ids' => [$a['brands'][1]]])->assertCreated()
        ->assertJsonPath('skipped.0.platform', 'facebook')->assertJsonPath('skipped.0.brand_name', 'Marca dos');
    $c = as_($a, 'designer')->getJson('/api/content/'.$r->json('ids.0'))->assertJsonCount(1, 'variants')->assertJsonPath('variants.0.text_override', 'Texto IG');
    expect(strtotime($c->json('variants.0.scheduled_at')))->toBe($t->timestamp);
});

it('PUB-07 una publicación fallida se puede editar y volver a programar sin perder sus intentos', function () {
    $a = agency();
    $id = draft($a);
    as_($a, 'designer')->postJson("/api/content/$id/publish-now")->assertOk();        // sin credenciales: falla
    DB::connection('platform')->update("UPDATE content_variants SET status = 'failed', next_retry_at = NULL WHERE content_item_id = ?", [$id]);
    DB::connection('platform')->update("UPDATE content_items SET status = 'failed' WHERE id = ?", [$id]);
    $v = as_($a, 'designer')->getJson("/api/content/$id")->json('lock_version');
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Corregida', 'lock_version' => $v,
        'variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'feed', 'scheduled_at' => now()->addDay()->toIso8601String()]]])->assertOk()->assertJsonPath('status', 'draft');
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertOk()->assertJsonPath('status', 'scheduled');
    withTokens($a);
    $variant = row('SELECT id FROM content_variants WHERE content_item_id = ?', [$id])->id;
    PublishVariantJob::dispatchSync($a['tenant'], $variant);
    expect(array_column(DB::connection('platform')->select('SELECT attempt_no FROM publish_attempts WHERE content_variant_id = ? ORDER BY 1', [$variant]), 'attempt_no'))->toBe([1, 2]);
});

it('PUB-03 no se programa TikTok sin sus opciones obligatorias', function () {
    $a = agency();
    $tt = second_account($a, 'tiktok');
    $id = draft($a, 0, 'designer', ['variants' => [['social_account_id' => $tt, 'format' => 'tiktok_video', 'scheduled_at' => now()->addDay()->toIso8601String(), 'tiktok' => ['privacy_level' => 'PUBLIC_TO_EVERYONE', 'consent' => true]]]]);
    DB::connection('platform')->delete('DELETE FROM content_variant_tiktok_options WHERE content_variant_id IN (SELECT id FROM content_variants WHERE content_item_id = ?)', [$id]);
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertStatus(422);
});

it('PUB-01 editar una publicación programada la mantiene en la cola de publicación', function () {
    $a = agency();
    withTokens($a);
    $id = draft($a, 0, 'designer', ['media_asset_ids' => [photo($a, 0, 'video', 12)]]);
    $v = as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertOk()->json('lock_version');
    as_($a, 'designer')->putJson("/api/content/$id", ['title' => 'Corregida', 'lock_version' => $v,
        'variants' => [['social_account_id' => $a['accounts'][0], 'format' => 'reel', 'scheduled_at' => now()->addDay()->toIso8601String()]]])->assertOk()->assertJsonPath('status', 'scheduled');
    as_($a, 'designer')->getJson("/api/content/$id")->assertJsonPath('variants.0.status', 'scheduled')->assertJsonPath('variants.0.format', 'reel');
});
