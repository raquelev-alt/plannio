<?php

namespace App\Sync\Jobs;

use App\Integrations\ConnectorRegistry;
use App\Integrations\Contracts\AdsConnector;
use App\Integrations\Contracts\PlatformConnector;
use App\Integrations\Data\ExternalPost;
use App\Integrations\Data\MetricPoint;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Exceptions\PermissionException;
use App\Integrations\Exceptions\TokenExpiredException;
use App\Integrations\IntegrationSettings;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** MET-01 · Trae de la red las métricas, publicaciones y campañas de una cuenta autorizada. Solo guarda lo que la red entrega. */
final class SyncAccountJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 900;

    /** @param bool $history primera vez: trae los últimos 30 días en lugar de los días recientes */
    public function __construct(public readonly string $tenantId, public readonly string $accountId, public readonly bool $history = false) {}

    public function uniqueId(): string
    {
        return $this->accountId;
    }

    public function handle(ConnectorRegistry $registry, TokenVault $vault, IntegrationSettings $integrations): void
    {
        $ctx = TenantContext::run($this->tenantId, function () use ($registry, $vault, $integrations) {
            $a = DB::selectOne('SELECT id, tenant_id, brand_id, platform_code, external_account_id, meta FROM social_accounts WHERE id = ? AND deleted_at IS NULL', [$this->accountId]);
            if ($a === null) {
                return null;
            }
            try {
                $c = $registry->for($a->platform_code, $integrations->for($a->platform_code));

                return [$a, $c, $vault->freshTokens($a->id, $a->tenant_id, $c)];
            } catch (\Throwable $e) {
                $this->fail_($a, $e);

                return null;
            }
        });
        if ($ctx === null) {
            return;
        }
        /** @var array{0:object,1:PlatformConnector,2:OAuthTokens} $ctx */
        [$a, $c, $tokens] = $ctx;
        $meta = json_decode($a->meta ?? '{}', true) ?: [];
        $to = new \DateTimeImmutable('today');
        $from = $to->modify($this->history ? '-29 days' : '-'.(int) config('plannio.sync.lookback_days').' days');
        $steps = $c instanceof AdsConnector && in_array($a->platform_code, ['meta_ads', 'google_ads'], true)
            ? ['ads' => fn () => $this->ads($a, $c, $tokens, $from, $to, $meta)]
            : ['account_metrics' => fn () => $this->metrics($a, $c->fetchAccountMetrics($tokens, $a->external_account_id, $from, $to)),
                'posts' => fn () => $this->posts($a, $c->fetchPosts($tokens, $a->external_account_id, $to->modify('-90 days'), $meta))];
        $failed = null;
        foreach ($steps as $kind => $step) {
            $at = now();
            $rows = 0;
            $error = null;
            try {
                $rows = $step();
            } catch (\Throwable $e) {
                $error = $failed = $e;
            }
            TenantContext::run($this->tenantId, fn () => DB::insert('INSERT INTO sync_runs (tenant_id, social_account_id, kind, status, range_start, range_end, rows_upserted, error, started_at, finished_at) VALUES (?,?,?,?,?,?,?,?,?,now())',
                [$a->tenant_id, $a->id, $kind, $error === null ? 'succeeded' : 'failed', $from->format('Y-m-d'), $to->format('Y-m-d'), $rows, $error === null ? null : mb_substr($error->getMessage(), 0, 500), $at]));
        }
        TenantContext::run($this->tenantId, fn () => $failed === null
            ? DB::update('UPDATE social_accounts SET last_synced_at = now(), last_error = NULL WHERE id = ?', [$a->id])
            : $this->fail_($a, $failed));
    }

    private function fail_(object $a, \Throwable $e): void
    {
        $reason = $e instanceof TokenExpiredException ? 'token_expired' : ($e instanceof PermissionException ? 'platform_restriction' : null);
        DB::update('UPDATE social_accounts SET last_error = ?, status = CASE WHEN ? THEN \'expired\' ELSE status END WHERE id = ?', [mb_substr($e->getMessage(), 0, 500), $reason === 'token_expired' ? 'true' : 'false', $a->id]);
        if ($reason !== null) {
            DB::update('UPDATE social_accounts SET admin_action_required = true, admin_action_reason = ?, admin_action_since = COALESCE(admin_action_since, now()) WHERE id = ?', [$reason, $a->id]);
        }
    }

    /** @param array<int,MetricPoint> $points */
    private function metrics(object $a, array $points): int
    {
        TenantContext::run($this->tenantId, function () use ($a, $points) {
            foreach (array_chunk($points, 200) as $chunk) {
                $args = [];
                foreach ($chunk as $p) {
                    array_push($args, $a->tenant_id, $a->id, $p->day->format('Y-m-d'), $p->metricCode, $p->value);
                }
                DB::insert('INSERT INTO account_metrics_daily (tenant_id, social_account_id, metric_on, metric_code, value) VALUES '.implode(',', array_fill(0, count($chunk), '(?,?,?,?,?)')).'
                    ON CONFLICT (tenant_id, social_account_id, metric_on, metric_code) DO UPDATE SET value = EXCLUDED.value, synced_at = now()', $args);
            }
        });

        return count($points);
    }

    /** @param array<int,ExternalPost> $posts */
    private function posts(object $a, array $posts): int
    {
        TenantContext::run($this->tenantId, function () use ($a, $posts) {
            foreach ($posts as $p) {
                $id = DB::selectOne('INSERT INTO external_posts (tenant_id, social_account_id, external_post_id, permalink, published_at, format, caption_excerpt, thumbnail_url) VALUES (?,?,?,?,?,?,?,?)
                    ON CONFLICT (tenant_id, social_account_id, external_post_id) DO UPDATE SET permalink = COALESCE(EXCLUDED.permalink, external_posts.permalink), published_at = EXCLUDED.published_at,
                      format = EXCLUDED.format, caption_excerpt = COALESCE(EXCLUDED.caption_excerpt, external_posts.caption_excerpt), thumbnail_url = EXCLUDED.thumbnail_url RETURNING id',
                    [$a->tenant_id, $a->id, $p->externalId, $p->permalink, $p->publishedAt->format(DATE_ATOM), $p->format, $p->caption === null ? null : mb_substr($p->caption, 0, 2000), $p->thumbnailUrl])->id;
                foreach ($p->metrics as $code => $value) {
                    // Valor acumulado al día de hoy, tal como lo entrega la red.
                    DB::insert('INSERT INTO post_metrics_daily (tenant_id, external_post_id, metric_on, metric_code, value) VALUES (?,?,current_date,?,?)
                        ON CONFLICT (tenant_id, external_post_id, metric_on, metric_code) DO UPDATE SET value = EXCLUDED.value, synced_at = now()', [$a->tenant_id, $id, $code, $value]);
                }
            }
        });

        return count($posts);
    }

    /** @param array<string,mixed> $meta */
    private function ads(object $a, AdsConnector $c, OAuthTokens $t, \DateTimeImmutable $from, \DateTimeImmutable $to, array $meta): int
    {
        $campaigns = $c->campaigns($t, $a->external_account_id, $meta);
        $metrics = $c->campaignMetrics($t, $a->external_account_id, $from, $to, $meta);

        return TenantContext::run($this->tenantId, function () use ($a, $campaigns, $metrics) {
            $ad = DB::selectOne('SELECT id, currency FROM ad_accounts WHERE social_account_id = ? LIMIT 1', [$a->id]);
            if ($ad === null) {
                return 0;
            }
            $ids = [];
            foreach ($campaigns as $x) {
                $ids[$x['external_id']] = DB::selectOne('INSERT INTO ad_campaigns (tenant_id, ad_account_id, external_id, name, objective, status, daily_budget, lifetime_budget, currency, start_on, end_on) VALUES (?,?,?,?,?,?,?,?,?,?,?)
                    ON CONFLICT (tenant_id, ad_account_id, external_id) DO UPDATE SET name = EXCLUDED.name, objective = EXCLUDED.objective, status = EXCLUDED.status, daily_budget = EXCLUDED.daily_budget,
                      lifetime_budget = EXCLUDED.lifetime_budget, start_on = EXCLUDED.start_on, end_on = EXCLUDED.end_on, synced_at = now() RETURNING id',
                    [$a->tenant_id, $ad->id, $x['external_id'], $x['name'], $x['objective'], $x['status'], $x['daily_budget'], $x['lifetime_budget'], $ad->currency, $x['start_on'], $x['end_on']])->id;
            }
            $n = 0;
            foreach ($metrics as $m) {
                if (! isset($ids[$m['campaign_id']])) {
                    continue;
                }
                $values = [$m['spend'], $m['impressions'], $m['reach'], $m['clicks'], $m['conversions'], $m['conversion_value']];
                $n++;
                if (DB::update("UPDATE ad_metrics_daily SET spend = ?, impressions = ?, reach = ?, clicks = ?, conversions = ?, conversion_value = ?, synced_at = now() WHERE ad_campaign_id = ? AND level = 'campaign' AND metric_on = ?", [...$values, $ids[$m['campaign_id']], $m['day']]) === 0) {
                    DB::insert("INSERT INTO ad_metrics_daily (tenant_id, level, ad_campaign_id, metric_on, currency, spend, impressions, reach, clicks, conversions, conversion_value) VALUES (?, 'campaign', ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [$a->tenant_id, $ids[$m['campaign_id']], $m['day'], $ad->currency, ...$values]);
                }
            }

            return count($ids) + $n;
        });
    }
}
