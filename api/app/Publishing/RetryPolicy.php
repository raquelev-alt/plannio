<?php

namespace App\Publishing;

use App\Integrations\Exceptions\FatalPublishException;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Integrations\Exceptions\RateLimitedException;
use App\Integrations\Exceptions\RetryableException;
use App\Integrations\Exceptions\TokenExpiredException;

/**
 * Decide qué hacer cuando una publicación falla. No depende de Laravel: se prueba sola.
 *
 *  - Error temporal → reintenta con espera creciente: 1, 3, 9, 27, 81 min (±20 %), tope 2 h.
 *  - La red pide esperar (429) → respeta su «Retry-After» si lo envía.
 *  - Acceso vencido → no reintenta; la variante falla y se marca acción administrativa.
 *  - Error definitivo (formato, permiso, texto largo) → no reintenta.
 *  - Integración sin configurar → no reintenta (se configura en el panel).
 */
final class RetryPolicy
{
    public function __construct(
        private readonly int $maxAttempts = 5,
        private readonly int $baseDelaySeconds = 60,
        private readonly int $multiplier = 3,
        private readonly int $maxDelaySeconds = 7200,
        private readonly float $jitterRatio = 0.2,
        /** @var callable(): float  devuelve un número entre 0 y 1 (inyectable para pruebas) */
        private $random = null,
    ) {}

    /** @param int $attemptNo intento que acaba de fallar (1 = primero) */
    public function decide(\Throwable $error, int $attemptNo): RetryDecision
    {
        if ($error instanceof TokenExpiredException) {
            return new RetryDecision(false, null, 'failed', true, 'token_expired');
        }
        if ($error instanceof FatalPublishException) {
            return new RetryDecision(false, null, 'failed', false, 'fatal');
        }
        if ($error instanceof NotConfiguredException) {
            return new RetryDecision(false, null, 'failed', true, 'not_configured');
        }
        if (!$error instanceof RetryableException) {
            // Error inesperado de nuestro código: se reintenta igual que uno temporal.
        }
        if ($attemptNo >= $this->maxAttempts) {
            return new RetryDecision(false, null, 'failed', false, 'max_attempts');
        }
        if ($error instanceof RateLimitedException && $error->retryAfterSeconds !== null) {
            return new RetryDecision(true, min(max($error->retryAfterSeconds, 1), $this->maxDelaySeconds), 'retrying', false, 'rate_limited');
        }
        return new RetryDecision(true, $this->backoff($attemptNo), 'retrying', false, $error instanceof RateLimitedException ? 'rate_limited' : 'temporary');
    }

    /** Espera antes del intento siguiente al número $attemptNo. */
    public function backoff(int $attemptNo): int
    {
        $raw = $this->baseDelaySeconds * ($this->multiplier ** max(0, $attemptNo - 1));
        $capped = min($raw, $this->maxDelaySeconds);
        $rand = $this->random ? ($this->random)() : mt_rand() / mt_getrandmax();
        $jitter = 1 + $this->jitterRatio * (2 * $rand - 1);           // entre 0,8 y 1,2
        return (int) max(1, min($this->maxDelaySeconds, round($capped * $jitter)));
    }

    public function maxAttempts(): int
    {
        return $this->maxAttempts;
    }
}
