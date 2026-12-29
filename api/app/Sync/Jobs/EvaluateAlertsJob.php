<?php

namespace App\Sync\Jobs;

use App\Support\DataOrigin;
use App\Support\Notify;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * ALE-01 · Revisa las reglas activas de cada agencia. Abre una alerta cuando se cumple la condición, no la repite mientras
 * siga abierta y la cierra sola cuando deja de cumplirse. Solo mira cuentas reales: las de ejemplo no generan alertas.
 */
final class EvaluateAlertsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    /** Reglas que Plannio sabe comprobar hoy. */
    public const KINDS = ['reach_drop', 'cost_per_result_spike', 'connection_expiring', 'post_outperform', 'commercial_date'];

    public function __construct(public readonly ?string $tenantId = null) {}

    public function handle(): void
    {
        $tenants = $this->tenantId !== null ? [$this->tenantId] : array_column(DB::connection('platform')->select("SELECT id FROM tenants WHERE status NOT IN ('suspended','cancelled')"), 'id');
        foreach ($tenants as $t) {
            try {
                TenantContext::run($t, fn () => $this->tenant($t));
            } catch (\Throwable $e) {
                report($e);                                        // una agencia con problemas no detiene a las demás
            }
        }
    }

    private function tenant(string $tenant): void
    {
        foreach (DB::select('SELECT id, brand_id, kind, threshold::float AS threshold, window_days FROM alert_rules WHERE is_active') as $r) {
            if (! in_array($r->kind, self::KINDS, true)) {
                continue;
            }
            $keep = [];
            foreach ($this->found($r) as $x) {
                $keep[] = $x->brand_id.'|'.$x->subject_id;
                $id = DB::selectOne('INSERT INTO alerts (tenant_id, brand_id, alert_rule_id, kind, severity, title, detail, subject_type, subject_id) SELECT ?,?,?,?,?,?,?,?,?::uuid
                    WHERE NOT EXISTS (SELECT 1 FROM alerts a WHERE a.kind = ? AND a.brand_id = ? AND a.subject_id = ?::uuid AND (a.resolved_at IS NULL OR a.dismissed_by IS NOT NULL AND a.resolved_at > now() - make_interval(days => ?::int)))
                    ON CONFLICT DO NOTHING RETURNING id', [$tenant, $x->brand_id, $r->id, $r->kind, $x->severity, $x->title, $x->detail, $x->subject_type, $x->subject_id, $r->kind, $x->brand_id, $x->subject_id, $r->window_days]);
                if ($id !== null) {
                    Notify::team($x->brand_id, 'alert', $x->title, $x->detail, $r->kind === 'connection_expiring' ? '/app/conexiones?marca='.$x->brand_id : '/app/resumen');
                }
            }
            foreach (DB::select('SELECT id, brand_id, subject_id FROM alerts WHERE alert_rule_id = ? AND resolved_at IS NULL', [$r->id]) as $a) {
                if (! in_array($a->brand_id.'|'.$a->subject_id, $keep, true)) {
                    DB::update('UPDATE alerts SET resolved_at = now() WHERE id = ?', [$a->id]);
                }
            }
        }
    }

    /** @return list<object> */
    private function found(object $r): array
    {
        $real = 'sa.deleted_at IS NULL AND NOT ('.DataOrigin::SAMPLE.')';
        $brand = "b.deleted_at IS NULL AND b.status = 'active' AND (?::uuid IS NULL OR b.id = ?::uuid)";
        $days = (int) $r->window_days;

        return match ($r->kind) {
            'connection_expiring' => DB::select("SELECT sa.brand_id, sa.id AS subject_id, 'social_account' AS subject_type, CASE WHEN sa.status IN ('expired','revoked') THEN 'critical' ELSE 'warning' END AS severity,
                  CASE WHEN sa.status IN ('expired','revoked') THEN 'Vuelve a conectar ' ELSE 'Pronto vence el acceso a ' END || p.name || ' de ' || b.name AS title, sa.display_name AS detail
                FROM social_accounts sa JOIN brands b ON b.id = sa.brand_id JOIN platforms p ON p.code = sa.platform_code LEFT JOIN account_credentials ac ON ac.social_account_id = sa.id
                WHERE $real AND $brand AND (sa.status IN ('expired','revoked','expiring') OR (ac.refresh_token_enc IS NULL AND sa.token_expires_at < now() + make_interval(days => ?::int)))", [$r->brand_id, $r->brand_id, $days]),
            'reach_drop' => array_map(fn ($x) => self::alert($x, 'brand', 'warning', "Bajó el alcance de {$x->name}", 'Cayó '.round($x->drop).'% frente a los '.$days.' días anteriores.'),
                DB::select("SELECT * FROM (SELECT b.id AS brand_id, b.id AS subject_id, b.name, sum(m.value) FILTER (WHERE m.metric_on >= current_date - ?::int)::float AS now, sum(m.value) FILTER (WHERE m.metric_on < current_date - ?::int)::float AS before,
                      count(DISTINCT m.metric_on) FILTER (WHERE m.metric_on < current_date - ?::int) AS d0, count(DISTINCT m.metric_on) FILTER (WHERE m.metric_on >= current_date - ?::int) AS d1,
                      (1 - sum(m.value) FILTER (WHERE m.metric_on >= current_date - ?::int) / nullif(sum(m.value) FILTER (WHERE m.metric_on < current_date - ?::int), 0))::float * 100 AS drop
                    FROM account_metrics_daily m JOIN metric_definitions md ON md.code = m.metric_code AND md.common_code = 'reach' JOIN social_accounts sa ON sa.id = m.social_account_id JOIN brands b ON b.id = sa.brand_id
                    WHERE $real AND $brand AND m.metric_on >= current_date - ?::int * 2 AND m.metric_on < current_date GROUP BY b.id) q WHERE q.before >= 100 AND q.drop >= ? AND q.d1 >= q.d0 - 1",
                    [$days, $days, $days, $days, $days, $days, $r->brand_id, $r->brand_id, $days, $r->threshold ?? 20])),
            'cost_per_result_spike' => array_map(fn ($x) => self::alert($x, 'ad_campaign', 'warning', "Subió el costo por resultado de «{$x->name}»", "Pasó de {$x->currency} ".number_format($x->before, 2)." a {$x->currency} ".number_format($x->now, 2).' por conversión.'),
                DB::select("SELECT * FROM (SELECT b.id AS brand_id, c.id AS subject_id, c.name, max(d.currency) AS currency,
                      (sum(d.spend) FILTER (WHERE d.metric_on >= current_date - ?::int) / nullif(sum(d.conversions) FILTER (WHERE d.metric_on >= current_date - ?::int), 0))::float AS now,
                      (sum(d.spend) FILTER (WHERE d.metric_on < current_date - ?::int) / nullif(sum(d.conversions) FILTER (WHERE d.metric_on < current_date - ?::int), 0))::float AS before
                    FROM ad_metrics_daily d JOIN ad_campaigns c ON c.id = d.ad_campaign_id JOIN ad_accounts aa ON aa.id = c.ad_account_id JOIN social_accounts sa ON sa.id = aa.social_account_id JOIN brands b ON b.id = sa.brand_id
                    WHERE $real AND $brand AND d.level = 'campaign' AND d.metric_on >= current_date - ?::int * 2 GROUP BY b.id, c.id) q WHERE q.before > 0 AND (q.now / q.before - 1) * 100 >= ?",
                    [$days, $days, $days, $days, $r->brand_id, $r->brand_id, $days, $r->threshold ?? 25])),
            'post_outperform' => array_map(fn ($x) => self::alert($x, 'external_post', 'positive', "Una publicación de {$x->name} supera su promedio", round($x->value).' interacciones; lo habitual son '.round($x->average).'. '.mb_substr((string) $x->caption_excerpt, 0, 80)),
                DB::select("WITH p AS (SELECT ep.id, sa.id AS account, b.id AS brand_id, b.name, ep.published_at, ep.caption_excerpt, (SELECT max(m.value) FROM post_metrics_daily m JOIN metric_definitions md ON md.code = m.metric_code AND md.common_code = 'interactions' WHERE m.external_post_id = ep.id)::float AS value
                      FROM external_posts ep JOIN social_accounts sa ON sa.id = ep.social_account_id JOIN brands b ON b.id = sa.brand_id WHERE $real AND $brand AND ep.published_at >= now() - interval '90 days')
                    SELECT p.id AS subject_id, p.brand_id, p.name, p.value, a.average, p.caption_excerpt FROM p JOIN LATERAL (SELECT avg(o.value) AS average, count(*) AS n FROM p o WHERE o.account = p.account AND o.id <> p.id AND o.value IS NOT NULL) a ON true
                    WHERE p.published_at >= now() - make_interval(days => ?::int) AND a.n >= 5 AND a.average >= 5 AND p.value >= a.average * ? / 100", [$r->brand_id, $r->brand_id, $days, $r->threshold ?? 200])),
            // Avisa solo si la marca aún no tiene nada preparado para ese día o los tres anteriores.
            default => array_map(fn ($x) => self::alert($x, 'commercial_date', 'info', "Se acerca {$x->date_name} y {$x->name} no tiene contenido", 'Es el '.\Illuminate\Support\Carbon::parse($x->date_on)->locale('es')->isoFormat('D [de] MMMM').'.'),
                DB::select("SELECT b.id AS brand_id, b.name, d.id AS subject_id, d.name AS date_name, d.date_on FROM commercial_dates d CROSS JOIN brands b WHERE $brand AND d.date_on BETWEEN current_date AND current_date + ?::int
                    AND EXISTS (SELECT 1 FROM social_accounts sa WHERE sa.brand_id = b.id AND $real)
                    AND NOT EXISTS (SELECT 1 FROM content_items ci JOIN content_variants cv ON cv.content_item_id = ci.id WHERE ci.brand_id = b.id AND ci.deleted_at IS NULL AND ci.status <> 'cancelled' AND (cv.scheduled_at AT TIME ZONE b.timezone)::date BETWEEN d.date_on - 3 AND d.date_on)",
                    [$r->brand_id, $r->brand_id, $days])),
        };
    }

    private static function alert(object $x, string $type, string $severity, string $title, string $detail): object
    {
        return (object) ['brand_id' => $x->brand_id, 'subject_id' => $x->subject_id, 'subject_type' => $type, 'severity' => $severity, 'title' => $title, 'detail' => $detail];
    }
}
