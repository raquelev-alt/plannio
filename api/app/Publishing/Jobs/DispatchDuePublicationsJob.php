<?php

namespace App\Publishing\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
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

    public function handle(): void
    {
        $due = DB::connection('platform')->select(<<<SQL
            SELECT tenant_id, id FROM content_variants
            WHERE (status = 'scheduled' AND scheduled_at <= now())
               OR (status = 'retrying'  AND next_retry_at <= now())
            ORDER BY COALESCE(next_retry_at, scheduled_at)
            LIMIT 500
        SQL);
        foreach ($due as $row) {
            PublishVariantJob::dispatch($row->tenant_id, $row->id)->onQueue('publishing');
        }
    }
}
