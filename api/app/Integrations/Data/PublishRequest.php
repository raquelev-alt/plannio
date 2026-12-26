<?php

namespace App\Integrations\Data;

final readonly class PublishRequest
{
    public function __construct(
        public string $idempotencyKey,     // variante + intento lógico; la plataforma no debe publicar dos veces
        public string $externalAccountId,
        public string $format,             // feed, carousel, reel, story, tiktok_video, yt_short, gbp_offer…
        public string $text,
        /** @var string[] URLs firmadas de los archivos */
        public array $mediaUrls = [],
        public ?string $firstComment = null,
        public ?string $ctaType = null,
        public ?string $ctaUrl = null,
        /** Opciones propias de la red, p. ej. TikTok: privacy_level, allow_comment, is_commercial… */
        public array $platformOptions = [],
    ) {}
}
