<?php

namespace App\Integrations\Exceptions;

/** Error temporal (5xx, tiempo de espera, red caída): se reintenta con espera creciente. */
class RetryableException extends \RuntimeException
{
    public function __construct(string $message, public readonly ?int $httpStatus = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
