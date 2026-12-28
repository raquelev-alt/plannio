<?php

namespace App\Ai;

final readonly class AiResult
{
    public function __construct(
        public string $summary,
        /** @var list<array{title:string,detail:string}> */
        public array $worked,
        /** @var list<array{title:string,detail:string}> */
        public array $notWorked,
        /** @var list<array{kind:string,title:string,detail:string,priority:string}> */
        public array $recommendations,
        /** @var list<array{key:string,reading:string}> indicadores elegidos por la IA; el valor lo pone Plannio, no el modelo */
        public array $relevantMetrics,
        public int $inputTokens,
        public int $outputTokens,
        public string $model,
        public ?string $requestId = null,
    ) {}
}
