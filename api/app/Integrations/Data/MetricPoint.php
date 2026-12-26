<?php

namespace App\Integrations\Data;

/** Un valor diario de una métrica. metricCode existe en metric_definitions (ej. ig.reach). */
final readonly class MetricPoint
{
    public function __construct(
        public string $metricCode,
        public \DateTimeImmutable $day,
        public float $value,
    ) {}
}
