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
        /** Credenciales propias de la cuenta (p. ej. el acceso de cada página de Facebook). Nulo = las de la autorización. */
        public ?OAuthTokens $tokens = null,
        /** @var array<string,mixed> datos no sensibles que el conector necesita después (página asociada, administrador…) */
        public array $meta = [],
        public ?string $picture = null,
    ) {}
}
