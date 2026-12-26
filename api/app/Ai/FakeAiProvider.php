<?php

namespace App\Ai;

use App\Ai\Contracts\AiProvider;

/**
 * IA de prueba: devuelve un análisis armado con las mismas métricas que recibe y
 * un uso de tokens realista, para que el consumo y el costo se vean con datos.
 */
final class FakeAiProvider implements AiProvider
{
    public function __construct(private readonly string $provider = 'anthropic', private readonly string $model = 'claude-modelo-de-prueba') {}

    public function provider(): string
    {
        return $this->provider;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function analyze(array $metricsSummary, string $brandName, string $periodLabel): AiResult
    {
        $reach = $metricsSummary['reach_change_pct'] ?? 0;
        $best = $metricsSummary['top_post'] ?? 'la publicación con más alcance';
        $input = 1800 + 12 * count($metricsSummary, COUNT_RECURSIVE);
        return new AiResult(
            summary: sprintf('%s: el alcance %s %.1f %% en %s.', $brandName, $reach >= 0 ? 'subió' : 'bajó', abs($reach), $periodLabel),
            worked: ["$best superó el promedio de alcance.", 'Los videos cortos rinden mejor que las fotos.'],
            notWorked: ['Las publicaciones con texto largo tuvieron menos interacciones.'],
            recommendations: [
                ['kind' => 'promote_post', 'title' => "Promocionar «{$best}»", 'detail' => 'Tiene más alcance que el promedio del mes.', 'stage_required' => 2],
                ['kind' => 'best_time', 'title' => 'Publicar entre 19:00 y 21:00', 'detail' => 'Es la franja con más actividad de la audiencia.', 'stage_required' => 1],
            ],
            inputTokens: $input,
            outputTokens: 650,
        );
    }
}
