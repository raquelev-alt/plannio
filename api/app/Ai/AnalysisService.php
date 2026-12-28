<?php

namespace App\Ai;

use App\Ai\Jobs\AnalyzeBrandJob;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Análisis de una marca con IA. Pedirlo solo reserva el cupo y guarda la foto de las métricas; la llamada al modelo,
 * que puede tardar minutos, la hace AnalyzeBrandJob en la cola «ai».
 */
final class AnalysisService
{
    public function __construct(private readonly AiSettings $settings) {}

    /** Límite mensual: el propio de la marca, si no el del plan, si no el general. @return array{used:int,limit:int,source:string,renews_on:string} */
    public static function quota(string $brandId): array
    {
        $own = DB::selectOne('SELECT monthly_limit FROM ai_brand_limits WHERE brand_id = ?', [$brandId])?->monthly_limit;
        $plan = DB::selectOne('SELECT ai_analyses_per_brand AS n FROM current_subscription()')?->n;

        // Los que hizo el proveedor de prueba no se muestran, así que tampoco gastan el límite.
        $fake = config('plannio.ai.fake') ? 0 : (int) DB::selectOne("SELECT count(*) AS n FROM ai_analyses WHERE brand_id = ? AND counts_to_quota AND status <> 'failed' AND model_name LIKE '%modelo-de-prueba%' AND created_at >= date_trunc('month', current_date)", [$brandId])->n;

        return ['used' => max(0, (int) DB::selectOne('SELECT ai_analyses_used(?, current_date) AS n', [$brandId])->n - $fake), 'limit' => (int) ($own ?? $plan ?? config('plannio.ai.analyses_per_brand_per_month')),
            'source' => $own !== null ? 'marca' : 'plan', 'renews_on' => now()->startOfMonth()->addMonthNoOverflow()->toDateString()];
    }

    /** @return string id del análisis, en cola */
    public function request(string $brandId, ?string $membershipId, \DateTimeImmutable $from, \DateTimeImmutable $to, bool $samples = false, string $trigger = 'manual'): string
    {
        $tenant = TenantContext::requireId();
        $ai = $this->settings->make();   // sin clave no se gasta cupo
        // Dos personas a la vez no pasan del límite: se atienden de a una por marca.
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["ai:$brandId"]);
        $counts = $trigger === 'manual';
        $q = self::quota($brandId);
        if ($counts && $q['used'] >= $q['limit']) {
            throw new QuotaExceededException("Esta marca ya usó sus {$q['limit']} análisis del mes. Se renuevan el ".date('d/m', strtotime($q['renews_on'])).'.');
        }
        $snapshot = MetricsSnapshot::build($brandId, $from, $to, $samples) ?? throw new NoMetricsException('Todavía no hay métricas de redes conectadas en este periodo. Conecta una cuenta o espera a la primera sincronización.');

        return DB::selectOne("INSERT INTO ai_analyses (tenant_id, brand_id, requested_by, trigger_source, model_provider, model_name, period_start, period_end, status, counts_to_quota, metrics, data_origin)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'queued', ?, ?::jsonb, ?) RETURNING id", [$tenant, $brandId, $membershipId, $trigger, $ai->provider(), $ai->model(), $from->format('Y-m-d'), $to->format('Y-m-d'),
            $counts ? 'true' : 'false', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $snapshot['origen']])->id;
    }

    public static function dispatch(string $tenantId, string $analysisId): void
    {
        AnalyzeBrandJob::dispatch($tenantId, $analysisId)->onQueue('ai');
    }

    /** Un análisis que no terminó (p. ej. el servidor se reinició) se cierra como fallido y devuelve su cupo. */
    public static function closeStale(string $brandId): void
    {
        DB::update("UPDATE ai_analyses SET status = 'failed', error_code = 'interrupted', error = 'El análisis no terminó. Comprueba que la cola de trabajos (Horizon) esté encendida y vuelve a pedirlo.', completed_at = now()
            WHERE brand_id = ? AND status IN ('queued','running') AND created_at < now() - interval '30 minutes'", [$brandId]);
    }

    public static function cost(string $provider, string $model, int $in, int $out): ?float
    {
        // El proveedor puede devolver el nombre con una versión añadida: se busca también por prefijo.
        $p = DB::selectOne("SELECT input_usd_per_mtok AS i, output_usd_per_mtok AS o FROM ai_model_prices WHERE model_provider = ? AND (model_name = ? OR ? LIKE model_name || '-%') AND valid_from <= current_date
            ORDER BY length(model_name) DESC, valid_from DESC LIMIT 1", [$provider, $model, $model]);

        return $p === null ? null : (new AiCostCalculator(["$provider/$model" => ['input' => (float) $p->i, 'output' => (float) $p->o]]))->cost($provider, $model, $in, $out);
    }
}
