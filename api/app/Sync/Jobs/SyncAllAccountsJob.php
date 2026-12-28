<?php

namespace App\Sync\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** MET-01 · Cada 4 horas encola la sincronización de las cuentas con autorización real (las de ejemplo se omiten). */
final class SyncAllAccountsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        foreach (DB::connection('platform')->select("SELECT sa.tenant_id, sa.id FROM social_accounts sa JOIN account_credentials ac ON ac.social_account_id = sa.id JOIN tenants t ON t.id = sa.tenant_id
            WHERE sa.deleted_at IS NULL AND sa.status IN ('connected','expiring') AND NOT ('fake' = ANY (ac.scopes)) AND t.status NOT IN ('suspended','cancelled') ORDER BY sa.last_synced_at NULLS FIRST") as $a) {
            SyncAccountJob::dispatch($a->tenant_id, $a->id)->onQueue('sync');
        }
        SyncCompetitorsJob::dispatch()->onQueue('sync');
    }
}
