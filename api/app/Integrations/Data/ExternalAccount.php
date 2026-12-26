<?php

namespace App\Integrations\Data;

final readonly class ExternalAccount
{
    public function __construct(
        public string $platform,
        public string $externalId,
        public string $displayName,
        public ?string $handle = null,
        public ?string $currency = null,   // solo cuentas publicitarias
    ) {}
}
