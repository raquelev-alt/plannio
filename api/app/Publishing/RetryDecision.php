<?php

namespace App\Publishing;

final readonly class RetryDecision
{
    public function __construct(
        public bool $retry,
        public ?int $delaySeconds,
        /** Estado que toma la variante: retrying · failed */
        public string $variantStatus,
        /** Si hay que avisar al área administrativa (acceso vencido) */
        public bool $requiresAdminAction = false,
        public string $reason = '',
    ) {}
}
