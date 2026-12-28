<?php

namespace App\Integrations\Data;

use App\Media\MediaFile;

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
        /** @var list<MediaFile> archivos en el orden de la publicación */
        public array $media = [],
        /** @var array<string,mixed> datos no sensibles de la cuenta (social_accounts.meta) */
        public array $accountMeta = [],
        public ?string $title = null,
    ) {}

    /** @return list<MediaFile> */
    public function images(): array
    {
        return array_values(array_filter($this->media, fn (MediaFile $m) => ! $m->isVideo()));
    }

    /** @return list<MediaFile> */
    public function videos(): array
    {
        return array_values(array_filter($this->media, fn (MediaFile $m) => $m->isVideo()));
    }
}
