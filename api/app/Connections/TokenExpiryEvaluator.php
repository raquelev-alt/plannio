<?php

namespace App\Connections;

/**
 * La «condicional» de accesos que vencen. No depende de Laravel.
 *
 * Resultado:
 *   status: connected · expiring · expired · revoked
 *   adminActionRequired + reason: lo que el área administrativa ve en su bandeja
 *   tryRefresh: si conviene intentar renovar el token automáticamente ahora
 */
final class TokenExpiryEvaluator
{
    public function __construct(private readonly int $warnDaysBefore = 7) {}

    public function evaluate(?\DateTimeImmutable $expiresAt, \DateTimeImmutable $now, bool $hasRefreshToken, bool $lastRefreshFailed = false, bool $revoked = false): ExpiryResult
    {
        if ($revoked) {
            return new ExpiryResult('revoked', true, 'permission_revoked', false, null);
        }
        if ($expiresAt === null) {
            // Algunas plataformas dan tokens sin fecha (o de larga duración): se vigilan por errores, no por fecha.
            return new ExpiryResult('connected', false, null, false, null);
        }
        $secondsLeft = $expiresAt->getTimestamp() - $now->getTimestamp();
        $daysLeft = (int) floor($secondsLeft / 86400);

        if ($secondsLeft <= 0) {
            return new ExpiryResult('expired', true, 'token_expired', $hasRefreshToken && !$lastRefreshFailed, 0);
        }
        if ($daysLeft < $this->warnDaysBefore) {
            // Con refresh token se intenta renovar solo; si ya falló o no hay, alguien debe pedir al cliente reautorizar.
            $needsHuman = !$hasRefreshToken || $lastRefreshFailed;
            return new ExpiryResult('expiring', $needsHuman, $needsHuman ? 'token_expiring' : null, $hasRefreshToken && !$lastRefreshFailed, $daysLeft);
        }
        return new ExpiryResult('connected', false, null, false, $daysLeft);
    }
}
