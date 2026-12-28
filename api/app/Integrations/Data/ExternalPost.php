<?php

namespace App\Integrations\Data;

/** Publicación que ya existe en la red, con las métricas que la red entrega (código => valor acumulado). */
final readonly class ExternalPost
{
    /** @param array<string,float> $metrics */
    public function __construct(
        public string $externalId,
        public \DateTimeImmutable $publishedAt,
        public string $format,             // image · video · reel · carousel · story · text
        public ?string $permalink = null,
        public ?string $caption = null,
        public ?string $thumbnailUrl = null,
        public array $metrics = [],
    ) {}
}
