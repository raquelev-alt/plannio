<?php

namespace App\Integrations\Data;

final readonly class OAuthTokens
{
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken,
        public ?\DateTimeImmutable $expiresAt,
        /** @var string[] */
        public array $scopes = [],
    ) {}
}
