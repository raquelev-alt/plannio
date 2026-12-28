<?php

namespace App\Sync\Jobs;

use App\Growth\CompetitorSync;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** Una vez al día actualiza los competidores de Instagram de las marcas con su Instagram conectado. */
final class SyncCompetitorsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $timeout = 600;

    public function handle(CompetitorSync $sync): void
    {
        foreach (DB::connection('platform')->select("SELECT c.tenant_id, c.id FROM competitor_accounts c JOIN tenants t ON t.id = c.tenant_id WHERE c.platform_code = 'instagram' AND c.status = 'active' AND t.status NOT IN ('suspended','cancelled')
            AND (c.last_synced_at IS NULL OR c.last_synced_at < now() - interval '20 hours') AND EXISTS (SELECT 1 FROM social_accounts sa JOIN account_credentials ac ON ac.social_account_id = sa.id
              WHERE sa.brand_id = c.brand_id AND sa.platform_code = 'instagram' AND sa.deleted_at IS NULL AND NOT ('fake' = ANY (ac.scopes))) LIMIT 500") as $c) {
            TenantContext::run($c->tenant_id, fn () => $sync->run($c->id));
        }
    }
}
