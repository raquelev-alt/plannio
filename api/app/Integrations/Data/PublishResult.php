<?php

namespace App\Integrations\Data;

final readonly class PublishResult
{
    public function __construct(
        public string $externalPostId,
        public ?string $permalink,
        public bool $isPrivate = false,    // p. ej. TikTok sin auditoría publica en privado
    ) {}
}
