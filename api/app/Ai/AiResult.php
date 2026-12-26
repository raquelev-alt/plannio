<?php

namespace App\Ai;

final readonly class AiResult
{
    public function __construct(
        public string $summary,
        /** @var string[] */
        public array $worked,
        /** @var string[] */
        public array $notWorked,
        /** @var array<int,array{kind:string,title:string,detail:string,stage_required:int}> */
        public array $recommendations,
        public int $inputTokens,
        public int $outputTokens,
    ) {}
}
