<?php

namespace App\Ai;

use App\Ai\Contracts\AiProvider;
use Illuminate\Support\Facades\DB;

/**
 * Genera un análisis con IA para una marca respetando la cuota y guardando tokens y costo.
 * Con PLANNIO_AI_FAKE=true usa FakeAiProvider (sin gastar dinero) y precios de prueba.
 */
final class AnalysisService
{
    public function __construct(private readonly AiProvider $ai, private readonly AiQuota $quota) {}

    /** @return string id del análisis creado */
    public function run(string $tenantId, string $brandId, ?string $membershipId, \DateTimeImmutable $from, \DateTimeImmutable $to, string $trigger = 'manual'): string
    {
        $countsToQuota = $trigger === 'manual';
        $used = (int) DB::selectOne('SELECT ai_analyses_used(?, ?) AS n', [$brandId, $to->format('Y-m-d')])->n;
        if (!$this->quota->canRun($used, $countsToQuota)) {
            throw new QuotaExceededException('Esta marca ya usó sus análisis del mes. Se renuevan el ' . $this->quota->renewsOn(new \DateTimeImmutable())->format('d/m') . '.');
        }

        $id = DB::selectOne(<<<SQL
            INSERT INTO ai_analyses (tenant_id, brand_id, requested_by, trigger_source, model_provider, model_name, period_start, period_end, status, counts_to_quota)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'running', ?) RETURNING id
        SQL, [$tenantId, $brandId, $membershipId, $trigger, $this->ai->provider(), $this->ai->model(), $from->format('Y-m-d'), $to->format('Y-m-d'), $countsToQuota])->id;

        try {
            $brand = DB::selectOne('SELECT name FROM brands WHERE id = ?', [$brandId]);
            $result = $this->ai->analyze($this->summary($brandId, $from, $to), $brand->name, $from->format('d/m') . ' al ' . $to->format('d/m'));
            $calc = new AiCostCalculator($this->prices());
            $cost = $calc->cost($this->ai->provider(), $this->ai->model(), $result->inputTokens, $result->outputTokens);

            DB::update(<<<SQL
                UPDATE ai_analyses SET status = 'succeeded', summary = ?, worked = ?, not_worked = ?,
                  input_tokens = ?, output_tokens = ?, cost_usd = ?, completed_at = now() WHERE id = ?
            SQL, [$result->summary, json_encode($result->worked), json_encode($result->notWorked), $result->inputTokens, $result->outputTokens, $cost, $id]);
            foreach ($result->recommendations as $r) {
                DB::insert('INSERT INTO ai_recommendations (tenant_id, ai_analysis_id, kind, title, detail, stage_required) VALUES (?, ?, ?, ?, ?, ?)',
                    [$tenantId, $id, $r['kind'], $r['title'], $r['detail'], $r['stage_required']]);
            }
            DB::statement(<<<SQL
                INSERT INTO tenant_usage_counters (tenant_id, metric, period_month, value) VALUES (?, 'ai_analyses', date_trunc('month', now())::date, 1)
                ON CONFLICT (tenant_id, metric, period_month) DO UPDATE SET value = tenant_usage_counters.value + 1, updated_at = now()
            SQL, [$tenantId]);
        } catch (\Throwable $e) {
            DB::update("UPDATE ai_analyses SET status = 'failed', error = ?, completed_at = now() WHERE id = ?", [mb_substr($e->getMessage(), 0, 500), $id]);
            throw $e;
        }
        return $id;
    }

    private function summary(string $brandId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        // Resumen compacto: totales por métrica común, variación contra el periodo anterior y mejor publicación.
        // Se envía resumido (no filas diarias) para gastar menos tokens.
        $days = $from->diff($to)->days + 1;
        $prevFrom = $from->modify("-$days days");
        $rows = DB::select(<<<SQL
            SELECT md.common_code,
                   sum(amd.value) FILTER (WHERE amd.metric_on BETWEEN ? AND ?) AS cur,
                   sum(amd.value) FILTER (WHERE amd.metric_on BETWEEN ? AND ?) AS prev
            FROM account_metrics_daily amd
            JOIN metric_definitions md ON md.code = amd.metric_code
            JOIN social_accounts sa ON sa.tenant_id = amd.tenant_id AND sa.id = amd.social_account_id
            WHERE sa.brand_id = ? AND md.common_code <> 'followers'
            GROUP BY md.common_code
        SQL, [$from->format('Y-m-d'), $to->format('Y-m-d'), $prevFrom->format('Y-m-d'), $from->modify('-1 day')->format('Y-m-d'), $brandId]);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->common_code] = ['current' => (float) $r->cur, 'previous' => (float) $r->prev];
        }
        if (isset($out['reach']) && $out['reach']['previous'] > 0) {
            $out['reach_change_pct'] = round(100 * ($out['reach']['current'] / $out['reach']['previous'] - 1), 1);
        }
        return $out;
    }

    private function prices(): array
    {
        $p = [];
        foreach (DB::select('SELECT DISTINCT ON (model_provider, model_name) * FROM ai_model_prices ORDER BY model_provider, model_name, valid_from DESC') as $r) {
            $p["{$r->model_provider}/{$r->model_name}"] = ['input' => (float) $r->input_usd_per_mtok, 'output' => (float) $r->output_usd_per_mtok];
        }
        return $p;
    }
}
