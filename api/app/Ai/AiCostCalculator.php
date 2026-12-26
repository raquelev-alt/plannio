<?php

namespace App\Ai;

/** Costo de una llamada a la IA con los precios de ai_model_prices (USD por millón de tokens). */
final class AiCostCalculator
{
    /** @param array<string,array{input:float,output:float}> $prices  clave "proveedor/modelo" */
    public function __construct(private readonly array $prices) {}

    public function cost(string $provider, string $model, int $inputTokens, int $outputTokens): float
    {
        $p = $this->prices["$provider/$model"] ?? throw new \InvalidArgumentException("Sin precio para $provider/$model en ai_model_prices.");
        return round(($inputTokens * $p['input'] + $outputTokens * $p['output']) / 1_000_000, 4);
    }
}
