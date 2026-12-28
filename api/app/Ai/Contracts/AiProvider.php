<?php

namespace App\Ai\Contracts;

use App\Ai\AiResult;

interface AiProvider
{
    /** anthropic · openai */
    public function provider(): string;

    public function model(): string;

    /**
     * Envía las métricas resumidas y devuelve el análisis validado con el uso de tokens.
     *
     * @param  array<string,mixed>  $snapshot  ver MetricsSnapshot
     */
    public function analyze(array $snapshot, string $brandName, string $periodLabel): AiResult;

    /**
     * Adapta un texto a cada red, sin pasar de su límite de caracteres.
     *
     * @param  array<string,int>  $limits  red => límite de caracteres
     * @param  list<string>  $hashtags  guardados de la marca
     * @return array{texts:array<string,string>,inputTokens:int,outputTokens:int}
     */
    public function adapt(string $text, array $limits, string $brandName, array $hashtags): array;

    /** Comprueba con el proveedor que la clave y el modelo funcionan, sin gastar tokens. @return array{ok:bool,detail:string} */
    public function verify(): array;
}
