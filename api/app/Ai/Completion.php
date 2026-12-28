<?php

namespace App\Ai;

final readonly class Completion
{
    public function __construct(
        /** @var array<string,mixed> */
        public array $json,
        public int $inputTokens,
        public int $outputTokens,
        public string $model,
        public ?string $requestId = null,
    ) {}
}
