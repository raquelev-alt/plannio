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
        /** Hasta cuándo se puede renovar sin pedir permiso otra vez. Nulo = la red no informa una fecha. */
        public ?\DateTimeImmutable $refreshExpiresAt = null,
    ) {}

    /** Fecha en la que alguien tendrá que volver a autorizar. Un acceso de horas que se renueva solo no cuenta como vencimiento. */
    public function reauthorizeAt(): ?\DateTimeImmutable
    {
        $short = $this->expiresAt !== null && $this->expiresAt->getTimestamp() - time() < 172800;

        return $this->refreshToken !== null && $short ? $this->refreshExpiresAt : $this->expiresAt;
    }
}
