<?php

namespace App\Integrations\Data;

/** Un comentario con sus respuestas, o una reseña. */
final class ExternalConversation
{
    /**
     * @param  'comment'|'review'  $kind
     * @param  list<array{id:string,body:string,at:\DateTimeImmutable,author:?string}>  $messages  lo que escribieron otras personas, del más antiguo al más nuevo
     * @param  array{id:?string,body:string,at:\DateTimeImmutable}|null  $brandReply  última respuesta de la marca en la red
     */
    public function __construct(
        public readonly string $id,
        public readonly string $kind,
        public readonly ?string $contact,
        public readonly array $messages,
        public readonly ?array $brandReply = null,
        public readonly ?int $rating = null,
        public readonly ?string $permalink = null,
    ) {}
}
