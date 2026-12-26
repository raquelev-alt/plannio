<?php

namespace App\Integrations\Exceptions;

/** La red pidió esperar (429) o se alcanzó un tope diario propio. */
class RateLimitedException extends RetryableException
{
    public function __construct(string $message, public readonly ?int $retryAfterSeconds = null, ?int $httpStatus = 429)
    {
        parent::__construct($message, $httpStatus);
    }
}
