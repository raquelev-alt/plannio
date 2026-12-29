<?php

namespace App\Integrations\Contracts;

use App\Integrations\Data\ExternalConversation;
use App\Integrations\Data\OAuthTokens;

/** Redes que entregan comentarios o reseñas y permiten responderlos con el nombre de la marca. */
interface InboxConnector
{
    /** Permiso de la red que se necesita para leer y responder. null si esta plataforma no tiene bandeja. @return list<string>|null */
    public function inboxScopes(): ?array;

    /** @param array<string,mixed> $meta @return list<ExternalConversation> */
    public function conversations(OAuthTokens $tokens, string $accountId, array $meta = []): array;

    /** Publica la respuesta en la red. Devuelve su identificador, o null si la red no lo entrega. */
    public function reply(OAuthTokens $tokens, string $accountId, string $conversationId, string $text): ?string;
}
