<?php

namespace App\Ai;

/** Falla de la IA con un motivo que la persona puede entender. $reason: no_key · auth · rate_limit · quota · timeout · unavailable · refused · invalid_response · bad_request */
final class AiException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly bool $retryable = false, public readonly ?int $retryAfter = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
