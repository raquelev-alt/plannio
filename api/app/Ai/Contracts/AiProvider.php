<?php

namespace App\Ai\Contracts;

use App\Ai\AiResult;

interface AiProvider
{
    /** anthropic · openai */
    public function provider(): string;

    public function model(): string;

    /** Envía las métricas resumidas y devuelve el análisis estructurado con el uso de tokens. */
    public function analyze(array $metricsSummary, string $brandName, string $periodLabel): AiResult;
}
