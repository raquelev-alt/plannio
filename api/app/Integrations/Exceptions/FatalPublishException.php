<?php

namespace App\Integrations\Exceptions;

/** Error que no se arregla reintentando (formato inválido, texto demasiado largo, permiso faltante). */
class FatalPublishException extends \RuntimeException
{
    public function __construct(string $message, public readonly ?string $platformCode = null, public readonly ?int $httpStatus = null)
    {
        parent::__construct($message);
    }
}
