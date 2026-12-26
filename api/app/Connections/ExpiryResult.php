<?php

namespace App\Connections;

final readonly class ExpiryResult
{
    public function __construct(
        public string $status,
        public bool $adminActionRequired,
        public ?string $reason,
        public bool $tryRefresh,
        public ?int $daysLeft,
    ) {}
}
