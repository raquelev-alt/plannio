<?php

namespace App\Publishing\Jobs;

use App\Publishing\ContentCopier;
use App\Publishing\Recurrence;
use App\Support\Audit;
use App\Support\Notify;
use App\Support\TenantContext;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * PUB-01 · Crea la siguiente repetición cuando falta una semana. Solo hay una repetición futura a la vez,
 * así que cancelar la original detiene la serie sin dejar publicaciones sueltas por meses.
 * Si la publicación exige aprobación, la repetición se envía al cliente en vez de programarse sola.
 */
final class GenerateRecurringContentJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    private const ACTIVE = "cr.is_active AND cr.next_run_at <= now() + interval '7 days' AND ci.deleted_at IS NULL AND b.deleted_at IS NULL AND b.status <> 'archived'
        AND ci.status IN ('scheduled','publishing','published','partially_published')";

    public function handle(): void
    {
        $due = DB::connection('platform')->select('SELECT cr.tenant_id, cr.id FROM content_recurrences cr JOIN content_items ci ON ci.tenant_id = cr.tenant_id AND ci.id = cr.content_item_id
            JOIN brands b ON b.tenant_id = ci.tenant_id AND b.id = ci.brand_id JOIN tenants t ON t.id = cr.tenant_id
            WHERE '.self::ACTIVE." AND t.status NOT IN ('suspended','cancelled') LIMIT 500");
        foreach ($due as $r) {
            TenantContext::run($r->tenant_id, fn () => $this->create($r->id));
        }
    }

    private function create(string $id): void
    {
        $r = DB::selectOne('SELECT cr.*, b.timezone FROM content_recurrences cr JOIN content_items ci ON ci.id = cr.content_item_id JOIN brands b ON b.id = ci.brand_id
            WHERE cr.id = ? AND '.self::ACTIVE.' FOR UPDATE OF cr SKIP LOCKED', [$id]);
        if ($r === null) {
            return;
        }
        $at = (new DateTimeImmutable($r->next_run_at))->setTimezone(new DateTimeZone($r->timezone));
        $now = new DateTimeImmutable;
        // Tras una pausa larga se retoma en la próxima fecha futura, sin crear publicaciones atrasadas.
        while ($at <= $now) {
            $at = Recurrence::next($at, $r->frequency, $r->every_n, $r->by_monthday);
        }
        if ($r->until_on !== null && $at->format('Y-m-d') > $r->until_on) {
            DB::update('UPDATE content_recurrences SET is_active = false WHERE id = ?', [$r->id]);

            return;
        }
        if ($at > $now->modify('+7 days')) {
            DB::update('UPDATE content_recurrences SET next_run_at = ?::timestamptz WHERE id = ?', [$at->format(DATE_ATOM), $r->id]);

            return;
        }
        $next = Recurrence::next($at, $r->frequency, $r->every_n, $r->by_monthday)->format(DATE_ATOM);
        DB::update('UPDATE content_recurrences SET next_run_at = ?::timestamptz WHERE id = ?', [$next, $r->id]);
        $item = DB::selectOne('SELECT * FROM content_items WHERE id = ?', [$r->content_item_id]);
        // Ya existe la de ese día (se volvió a guardar la original): no se repite.
        if (DB::selectOne("SELECT 1 AS x FROM audit_events ae JOIN content_variants cv ON cv.content_item_id = ae.subject_id WHERE ae.action = 'content.recurred' AND ae.after->>'from' = ?
            AND (cv.scheduled_at AT TIME ZONE ?)::date = ?::date", [$item->id, $r->timezone, $at->format('Y-m-d')]) !== null) {
            return;
        }
        $first = DB::selectOne('SELECT min(scheduled_at) AS at FROM content_variants WHERE content_item_id = ?', [$item->id])->at;
        $shift = $at->getTimestamp() - (new DateTimeImmutable((string) $first))->getTimestamp();
        $copy = (new ContentCopier)->copy($item, $item->brand_id, $item->created_by, $item->title,
            fn (?string $d) => $d === null ? null : (new DateTimeImmutable($d))->modify("$shift seconds")->format(DATE_ATOM));
        if ($item->approval_required) {
            DB::insert('INSERT INTO approval_requests (tenant_id, content_item_id, requested_by) VALUES (?,?,?)', [$r->tenant_id, $copy['id'], $item->created_by]);
            DB::update("UPDATE content_items SET status = 'pending_approval', schedule_mode = 'scheduled' WHERE id = ?", [$copy['id']]);
            Notify::brand($item->brand_id, ['approve'], 'approval_requested', 'Tienes una publicación por aprobar', $item->title, '/portal/aprobar');
        } else {
            DB::update("UPDATE content_variants SET status = 'scheduled' WHERE content_item_id = ?", [$copy['id']]);
            DB::update("UPDATE content_items SET status = 'scheduled', schedule_mode = 'scheduled' WHERE id = ?", [$copy['id']]);
        }
        Audit::log('content.recurred', 'content_item', $copy['id'], null, ['from' => $item->id]);
    }
}
