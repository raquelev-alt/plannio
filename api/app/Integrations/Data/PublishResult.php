<?php

namespace App\Integrations\Data;

final readonly class PublishResult
{
    public function __construct(
        public string $externalPostId,
        public ?string $permalink,
        public bool $isPrivate = false,    // p. ej. TikTok sin auditoría publica en privado
        /** false = la red aceptó el envío y sigue procesando; todavía no está publicado */
        public bool $confirmed = true,
        /** identificador con el que se consulta el envío (publish_id, contenedor, video…) */
        public ?string $ref = null,
        public ?string $detail = null,
    ) {}

    /** La red recibió el contenido, pero aún no confirma la publicación. */
    public static function submitted(string $ref, ?string $detail = null): self
    {
        return new self('', null, false, false, $ref, $detail);
    }
}
