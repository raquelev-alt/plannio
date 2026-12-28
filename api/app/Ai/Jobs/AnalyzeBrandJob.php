<?php

namespace App\Ai\Jobs;

use App\Ai\AiException;
use App\Ai\AiResult;
use App\Ai\AiSettings;
use App\Ai\AnalysisService;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Llama al modelo y guarda el análisis. La llamada ocurre sin transacción abierta. */
final class AnalyzeBrandJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 640;

    private const MAX_CALLS = 3;

    public function __construct(public readonly string $tenantId, public readonly string $analysisId) {}

    public function handle(AiSettings $settings): void
    {
        $a = TenantContext::run($this->tenantId, function () {
            $a = DB::selectOne("SELECT a.*, b.name AS brand FROM ai_analyses a JOIN brands b ON b.id = a.brand_id WHERE a.id = ? AND a.status = 'queued' FOR UPDATE OF a SKIP LOCKED", [$this->analysisId]);
            if ($a !== null) {
                DB::update("UPDATE ai_analyses SET status = 'running' WHERE id = ?", [$a->id]);
            }

            return $a;
        });
        if ($a === null) {
            return;
        }
        $started = microtime(true);
        $result = null;
        $error = null;
        for ($call = 1; $call <= self::MAX_CALLS; $call++) {
            try {
                $result = $settings->make()->analyze(json_decode($a->metrics, true), $a->brand, date('d/m/Y', strtotime($a->period_start)).' al '.date('d/m/Y', strtotime($a->period_end)));
                $error = null;
                break;
            } catch (AiException $e) {
                $error = $e;
                $wait = min($e->retryAfter ?? 5 * $call, 60);
                // Una respuesta inválida se paga: se reintenta una sola vez.
                if (! $e->retryable || ($e->reason === 'invalid_response' && $call >= 2) || $call === self::MAX_CALLS || microtime(true) - $started + $wait > 280) {
                    break;
                }
                sleep(app()->environment('testing') ? 0 : $wait);
            } catch (\Throwable $e) {
                $error = $e;
                break;
            }
        }
        $ms = (int) ((microtime(true) - $started) * 1000);
        TenantContext::run($this->tenantId, fn () => $result !== null ? $this->saved($a, $result, $ms) : $this->failed_($a, $error, $ms));
    }

    private function saved(object $a, AiResult $r, int $ms): void
    {
        $cost = AnalysisService::cost($a->model_provider, $r->model, $r->inputTokens, $r->outputTokens);
        $json = fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // El valor de cada métrica sale de la foto guardada, no de lo que escriba el modelo.
        $byKey = array_column(json_decode($a->metrics, true)['indicadores'] ?? [], null, 'clave');
        $relevant = array_map(fn ($m) => $byKey[$m['key']] + ['lectura' => $m['reading']], array_values(array_filter($r->relevantMetrics, fn ($m) => isset($byKey[$m['key']]))));
        DB::update("UPDATE ai_analyses SET status = 'succeeded', model_name = ?, summary = ?, worked = ?::jsonb, not_worked = ?::jsonb, actions = ?::jsonb, relevant_metrics = ?::jsonb, input_tokens = ?, output_tokens = ?, cost_usd = ?,
            request_ref = ?, duration_ms = ?, completed_at = now() WHERE id = ?", [$r->model, $r->summary, $json($r->worked), $json($r->notWorked), $json($r->recommendations), $json($relevant), $r->inputTokens, $r->outputTokens, $cost, $r->requestId, $ms, $a->id]);
        foreach ($r->recommendations as $x) {
            DB::insert('INSERT INTO ai_recommendations (tenant_id, ai_analysis_id, kind, title, detail, stage_required) VALUES (?, ?, ?, ?, ?, 1)', [$a->tenant_id, $a->id, $x['kind'], $x['title'], $x['detail']]);
        }
        DB::statement("INSERT INTO tenant_usage_counters (tenant_id, metric, period_month, value) VALUES (?, 'ai_analyses', date_trunc('month', now())::date, 1)
            ON CONFLICT (tenant_id, metric, period_month) DO UPDATE SET value = tenant_usage_counters.value + 1, updated_at = now()", [$a->tenant_id]);
        Log::info('Análisis con IA terminado', ['analysis' => $a->id, 'provider' => $a->model_provider, 'model' => $r->model, 'input_tokens' => $r->inputTokens, 'output_tokens' => $r->outputTokens, 'cost_usd' => $cost, 'ms' => $ms, 'request' => $r->requestId]);
    }

    private function failed_(object $a, ?\Throwable $e, int $ms): void
    {
        $known = $e instanceof AiException || $e instanceof NotConfiguredException;
        DB::update("UPDATE ai_analyses SET status = 'failed', error_code = ?, error = ?, duration_ms = ?, completed_at = now() WHERE id = ?",
            [$e instanceof AiException ? $e->reason : ($known ? 'no_key' : 'internal'), $known ? mb_substr($e->getMessage(), 0, 500) : 'Ocurrió un error interno. Quedó registrado para revisarlo.', $ms, $a->id]);
        if (! $known && $e !== null) {
            report($e);
        }
        Log::warning('Análisis con IA fallido', ['analysis' => $a->id, 'provider' => $a->model_provider, 'reason' => $e instanceof AiException ? $e->reason : 'internal', 'ms' => $ms]);
    }
}
