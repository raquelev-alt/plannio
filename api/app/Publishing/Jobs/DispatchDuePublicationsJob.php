<?php

namespace App\Publishing\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Corre cada minuto (Schedule::job(...)->everyMinute()->withoutOverlapping()).
 * Encola las variantes programadas cuya hora llegó y los reintentos vencidos.
 * Usa el rol plannio_platform (lee todas las agencias); cada PublishVariantJob fija su agencia.
 */
final class DispatchDuePublicationsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    /** Una publicación con más de un día de retraso ya no sale sola: su momento pasó. */
    private const MAX_DELAY_HOURS = 24;

    public function handle(): void
    {
        $db = DB::connection('platform');
        $this->flagUnconfirmed($db);
        $this->flagExpired($db);

        foreach ($db->select("SELECT tenant_id, id FROM content_variants WHERE status = 'publishing' AND submitted_at IS NOT NULL AND next_check_at <= now() ORDER BY next_check_at LIMIT 500") as $row) {
            ConfirmPublicationJob::dispatch($row->tenant_id, $row->id)->onQueue('publishing');
        }

        $due = $db->select(<<<SQL
            SELECT cv.tenant_id, cv.id FROM content_variants cv
            JOIN content_items ci ON ci.tenant_id = cv.tenant_id AND ci.id = cv.content_item_id
            JOIN brands b ON b.tenant_id = ci.tenant_id AND b.id = ci.brand_id
            JOIN tenants t ON t.id = cv.tenant_id
            WHERE ((cv.status = 'scheduled' AND cv.scheduled_at <= now())
                OR (cv.status = 'retrying'  AND cv.next_retry_at <= now()))
              AND ci.deleted_at IS NULL AND b.deleted_at IS NULL AND b.status <> 'archived'
              AND t.status NOT IN ('suspended','cancelled')
            ORDER BY COALESCE(cv.next_retry_at, cv.scheduled_at)
            LIMIT 500
        SQL);
        foreach ($due as $row) {
            PublishVariantJob::dispatch($row->tenant_id, $row->id)->onQueue('publishing');
        }
    }

    /** Quedaron en «publishing» porque el proceso se cortó: no se sabe si la red las recibió, así que decide una persona. */
    private function flagUnconfirmed(ConnectionInterface $db): void
    {
        $this->fail($db, "cv.status = 'publishing' AND cv.submitted_at IS NULL AND cv.updated_at < now() - make_interval(mins => ?)", [(int) config('plannio.publishing.stuck_after_minutes')],
            'No pudimos confirmar si se publicó. Revisa la cuenta en la red antes de reintentar, para no publicarla dos veces.');
        // La red la recibió, pero nunca confirmó.
        $this->fail($db, "cv.status = 'publishing' AND cv.submitted_at < now() - make_interval(hours => ?)", [(int) config('plannio.publishing.confirm_max_hours')],
            'La red recibió la publicación, pero no confirmó que esté publicada. Revísala en la red antes de reintentar.');
    }

    /** Vencieron mientras la agencia estaba suspendida o la marca archivada. */
    private function flagExpired(ConnectionInterface $db): void
    {
        $this->fail($db, "cv.status = 'scheduled' AND cv.scheduled_at < now() - make_interval(hours => ?)", [self::MAX_DELAY_HOURS],
            'No salió a su hora y pasó más de un día. Edítala y reprográmala.');
    }

    /** @param list<mixed> $args */
    private function fail(ConnectionInterface $db, string $where, array $args, string $message): void
    {
        $rows = $db->select("UPDATE content_variants cv SET status = 'failed', next_retry_at = NULL, last_error = ? FROM tenants t
            WHERE t.id = cv.tenant_id AND t.status NOT IN ('suspended','cancelled') AND $where RETURNING cv.content_item_id", [$message, ...$args]);
        foreach (array_unique(array_column($rows, 'content_item_id')) as $item) {
            $db->select('SELECT refresh_content_item_status(?)', [$item]);
        }
    }
}
