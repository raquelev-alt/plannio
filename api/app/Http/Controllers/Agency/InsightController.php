<?php

namespace App\Http\Controllers\Agency;

use App\Ai\AnalysisService;
use App\Ai\QuotaExceededException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** MET-02/03/05, POR-01, REP-03/14 · Resumen, panel de la marca, glosario, reporte en pantalla y análisis con IA. */
final class InsightController extends Controller
{
    /** Resumen de la agencia (o del cliente, limitado a sus marcas): pendientes del día e indicadores del periodo. */
    public function summary(Request $request): JsonResponse
    {
        $this->need('brands.view');
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'in:7,14,30,90']])['days'] ?? 30);
        $a = $this->access();
        [$wb, $ab] = $a->brandFilter('b.id');
        [$wc, $ac] = $a->brandFilter('ci.brand_id');
        [$ws, $as] = $a->brandFilter('sa.brand_id');

        $todo = [
            'pending_approval' => (int) DB::selectOne("SELECT count(*) AS n FROM content_items ci WHERE ci.deleted_at IS NULL AND ci.status = 'pending_approval' AND $wc", $ac)->n,
            'failed' => $a->isClient() ? null : (int) DB::selectOne("SELECT count(*) AS n FROM content_items ci WHERE ci.deleted_at IS NULL AND ci.status IN ('failed','partially_published') AND $wc", $ac)->n,
            'expiring' => $a->isClient() ? null : (int) DB::selectOne("SELECT count(*) AS n FROM social_accounts sa WHERE sa.deleted_at IS NULL AND sa.admin_action_required AND $ws", $as)->n,
            'drafts' => $a->isClient() ? null : (int) DB::selectOne("SELECT count(*) AS n FROM content_items ci WHERE ci.deleted_at IS NULL AND ci.status = 'draft' AND $wc", $ac)->n,
        ];
        $brands = DB::select("SELECT b.id, b.name, b.sector, b.color,
              (SELECT coalesce(json_agg(DISTINCT sa.platform_code), '[]'::json) FROM social_accounts sa WHERE sa.brand_id = b.id AND sa.deleted_at IS NULL) AS platforms
            FROM brands b WHERE b.deleted_at IS NULL AND b.status = 'active' AND $wb ORDER BY b.name", $ab);
        $totals = $this->totals($days, $ws, $as);
        foreach ($brands as $b) {
            $b->platforms = json_decode($b->platforms);
            $b->metrics = $this->totals($days, 'sa.brand_id = ?', [$b->id]);
        }
        $alerts = DB::select("SELECT al.id, al.brand_id, b.name AS brand_name, al.kind, al.severity, al.title, al.detail, al.opened_at
            FROM alerts al JOIN brands b ON b.id = al.brand_id WHERE al.resolved_at IS NULL AND $wb ORDER BY al.opened_at DESC LIMIT 10", $ab);

        return response()->json(['days' => $days, 'todo' => $todo, 'totals' => $totals, 'series' => $this->series($days, $ws, $as), 'brands' => $brands, 'alerts' => $alerts,
            'demo_data' => (bool) config('plannio.force_fake_connectors')]);
    }

    /** Panel de la marca: serie diaria por indicador común (con el periodo anterior, para comparar) y desglose por red. */
    public function brand(Request $request, string $brand): JsonResponse
    {
        $this->needBrand('metrics.view', $brand);
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'in:7,14,30,90']])['days'] ?? 30);
        $series = DB::select("SELECT md.common_code, amd.metric_on, sum(amd.value)::float AS value
            FROM account_metrics_daily amd JOIN social_accounts sa ON sa.id = amd.social_account_id JOIN metric_definitions md ON md.code = amd.metric_code
            WHERE sa.brand_id = ? AND sa.deleted_at IS NULL AND amd.metric_on >= current_date - (?::int * 2) AND md.common_code IN ('reach','interactions','followers','clicks')
            GROUP BY md.common_code, amd.metric_on ORDER BY amd.metric_on", [$brand, $days]);
        $byPlatform = DB::select("SELECT sa.platform_code, md.common_code,
              CASE WHEN md.common_code = 'followers' THEN max(amd.value) ELSE sum(amd.value) END::float AS value
            FROM account_metrics_daily amd JOIN social_accounts sa ON sa.id = amd.social_account_id JOIN metric_definitions md ON md.code = amd.metric_code
            WHERE sa.brand_id = ? AND sa.deleted_at IS NULL AND amd.metric_on >= current_date - ?::int AND md.common_code IS NOT NULL
            GROUP BY sa.platform_code, md.common_code ORDER BY sa.platform_code", [$brand, $days]);

        return response()->json(['days' => $days, 'totals' => $this->totals($days, 'sa.brand_id = ?', [$brand]), 'series' => $series, 'by_platform' => $byPlatform,
            'brand' => DB::selectOne('SELECT id, name, sector, color, timezone FROM brands WHERE id = ?', [$brand]),
            'demo_data' => (bool) config('plannio.force_fake_connectors')]);
    }

    /** REP-01 · Reporte en pantalla del periodo: una marca o todas las que la persona puede ver. */
    public function report(Request $request): JsonResponse
    {
        $this->need('reports.view');
        $q = $request->validate(['days' => ['nullable', 'integer', 'in:7,14,30,90'], 'brand_id' => ['nullable', 'uuid']]);
        $days = (int) ($q['days'] ?? 30);
        [$where, $args] = $this->access()->brandFilter('b.id');
        if (! empty($q['brand_id'])) {
            $this->needBrand('reports.view', $q['brand_id']);
            [$where, $args] = ['b.id = ?', [$q['brand_id']]];
        }
        $brands = DB::select("SELECT b.id, b.name, b.color FROM brands b WHERE b.deleted_at IS NULL AND b.status = 'active' AND $where ORDER BY b.name", $args);
        $ids = array_column($brands, 'id');
        $in = $ids === [] ? 'FALSE' : 'sa.brand_id IN ('.implode(',', array_fill(0, count($ids), '?')).')';
        foreach ($brands as $b) {
            $b->metrics = $this->totals($days, 'sa.brand_id = ?', [$b->id]);
        }
        $platforms = DB::select("SELECT sa.platform_code, md.common_code, sum(amd.value)::float AS value
            FROM account_metrics_daily amd JOIN social_accounts sa ON sa.id = amd.social_account_id JOIN metric_definitions md ON md.code = amd.metric_code
            WHERE sa.deleted_at IS NULL AND amd.metric_on >= current_date - ?::int AND md.common_code IN ('reach','interactions','clicks','video_views') AND $in
            GROUP BY sa.platform_code, md.common_code ORDER BY sa.platform_code", array_merge([$days], $ids));
        // De cada publicación se toma su último valor: las métricas por publicación son acumuladas, no se suman por día.
        $top = DB::select("SELECT ep.id, sa.platform_code, b.name AS brand_name, ep.permalink, ep.published_at, coalesce(ci.title, ep.caption_excerpt, 'Publicación sin texto') AS title,
              (SELECT cim.media_asset_id FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id AND ma.deleted_at IS NULL AND ma.kind = 'image' WHERE cim.content_item_id = ci.id ORDER BY cim.position LIMIT 1) AS thumb_id,
              v.reach, v.interactions, v.views
            FROM external_posts ep JOIN social_accounts sa ON sa.id = ep.social_account_id JOIN brands b ON b.id = sa.brand_id
              LEFT JOIN content_variants cv ON cv.id = ep.content_variant_id LEFT JOIN content_items ci ON ci.id = cv.content_item_id
              JOIN LATERAL (SELECT max(l.value) FILTER (WHERE l.common_code = 'reach')::float AS reach, max(l.value) FILTER (WHERE l.common_code = 'interactions')::float AS interactions,
                  max(l.value) FILTER (WHERE l.common_code IN ('video_views','impressions'))::float AS views
                FROM (SELECT DISTINCT ON (pm.metric_code) md.common_code, pm.value FROM post_metrics_daily pm JOIN metric_definitions md ON md.code = pm.metric_code
                  WHERE pm.external_post_id = ep.id ORDER BY pm.metric_code, pm.metric_on DESC) l) v ON true
            WHERE sa.deleted_at IS NULL AND ep.published_at >= current_date - ?::int AND $in AND coalesce(v.reach, v.views) IS NOT NULL
            ORDER BY coalesce(v.reach, v.views) DESC LIMIT 6", array_merge([$days], $ids));
        $published = (int) DB::selectOne("SELECT count(*) AS n FROM external_posts ep JOIN social_accounts sa ON sa.id = ep.social_account_id
            WHERE sa.deleted_at IS NULL AND ep.published_at >= current_date - ?::int AND $in", array_merge([$days], $ids))->n;

        return response()->json(['days' => $days, 'from' => now()->subDays($days)->toDateString(), 'to' => now()->toDateString(), 'totals' => $this->totals($days, $in, $ids), 'series' => $this->series($days, $in, $ids),
            'brands' => $brands, 'platforms' => $platforms, 'top_posts' => $top, 'published' => $published, 'demo_data' => (bool) config('plannio.force_fake_connectors')]);
    }

    /** MET-05: glosario de métricas (qué mide, por qué no se compara entre redes y su retraso). */
    public function glossary(): JsonResponse
    {
        return response()->json(['data' => DB::select('SELECT md.code, md.platform_code, md.common_code, md.name, md.unit, md.description, md.comparability_note, md.data_delay_hours
            FROM metric_definitions md ORDER BY md.common_code NULLS LAST, md.platform_code')]);
    }

    public function analyses(string $brand): JsonResponse
    {
        $this->needBrand('reports.view', $brand);
        $rows = DB::select('SELECT id, trigger_source, model_provider, model_name, period_start, period_end, status, summary, worked, not_worked, created_at
            FROM ai_analyses WHERE brand_id = ? ORDER BY created_at DESC LIMIT 12', [$brand]);
        foreach ($rows as $r) {
            $r->worked = json_decode((string) $r->worked);
            $r->not_worked = json_decode((string) $r->not_worked);
            $r->recommendations = DB::select('SELECT id, kind, title, detail, stage_required, status FROM ai_recommendations WHERE ai_analysis_id = ?', [$r->id]);
        }
        $used = (int) DB::selectOne('SELECT ai_analyses_used(?, current_date) AS n', [$brand])->n;

        return response()->json(['data' => $rows, 'quota' => ['used' => $used, 'limit' => (int) config('plannio.ai.analyses_per_brand_per_month')], 'demo' => (bool) config('plannio.ai.fake')]);
    }

    public function analyze(Request $request, string $brand, AnalysisService $service): JsonResponse
    {
        $this->needBrand('ai.analyze', $brand, 'work');
        $d = $request->validate(['days' => ['nullable', 'integer', 'in:7,14,30']]);
        $to = new \DateTimeImmutable('yesterday');
        $from = $to->modify('-'.(($d['days'] ?? 30) - 1).' days');
        try {
            $id = $service->run($this->access()->tenantId, $brand, $this->access()->membershipId, $from, $to, 'manual');
        } catch (QuotaExceededException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'quota_exceeded'], 422);
        }

        return response()->json(['id' => $id, 'demo' => (bool) config('plannio.ai.fake')], 201);
    }

    /**
     * Valor por día del periodo y del periodo anterior (mismo número de días), para dibujar la comparación.
     *
     * @param  list<string>  $args
     * @return list<object>
     */
    private function series(int $days, string $where, array $args): array
    {
        return DB::select("SELECT md.common_code, amd.metric_on, sum(amd.value)::float AS value
            FROM account_metrics_daily amd JOIN social_accounts sa ON sa.id = amd.social_account_id JOIN metric_definitions md ON md.code = amd.metric_code
            WHERE sa.deleted_at IS NULL AND amd.metric_on >= current_date - (?::int * 2) AND md.common_code IN ('reach','interactions','clicks') AND $where
            GROUP BY md.common_code, amd.metric_on ORDER BY amd.metric_on", array_merge([$days], $args));
    }

    /**
     * @param  list<string>  $args
     * @return array<string,float|null>
     */
    private function totals(int $days, string $where, array $args): array
    {
        $rows = DB::select("SELECT md.common_code,
              sum(amd.value) FILTER (WHERE amd.metric_on >= current_date - ?::int)::float AS cur,
              sum(amd.value) FILTER (WHERE amd.metric_on < current_date - ?::int)::float AS prev
            FROM account_metrics_daily amd JOIN social_accounts sa ON sa.id = amd.social_account_id JOIN metric_definitions md ON md.code = amd.metric_code
            WHERE sa.deleted_at IS NULL AND amd.metric_on >= current_date - (?::int * 2) AND md.common_code IN ('reach','interactions','clicks') AND $where
            GROUP BY md.common_code", array_merge([$days, $days, $days], $args));
        $out = [];
        foreach ($rows as $r) {
            $out[$r->common_code] = $r->cur;
            $out[$r->common_code.'_change'] = ($r->prev !== null && $r->prev > 0) ? round(($r->cur - $r->prev) / $r->prev * 100, 1) : null;
        }

        return $out;
    }
}
