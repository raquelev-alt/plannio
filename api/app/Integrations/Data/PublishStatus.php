<?php

namespace App\Integrations\Data;

/** Respuesta de la red al preguntar por un envío. */
final readonly class PublishStatus
{
    private function __construct(
        public string $state,              // processing · confirmed · rejected
        public ?string $externalPostId = null,
        public ?string $permalink = null,
        public bool $isPrivate = false,
        public ?string $detail = null,
        public ?string $ref = null,        // cambia cuando el envío pasa al paso siguiente
    ) {}

    public static function processing(?string $detail = null, ?string $ref = null): self
    {
        return new self('processing', detail: $detail, ref: $ref);
    }

    public static function confirmed(string $postId, ?string $permalink, bool $private = false): self
    {
        return new self('confirmed', $postId, $permalink, $private);
    }

    public static function rejected(string $detail): self
    {
        return new self('rejected', detail: $detail);
    }
}
