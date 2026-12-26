<?php

namespace App\Publishing;

use App\Integrations\Exceptions\RateLimitedException;

/**
 * Topes diarios propios antes de llamar a la red (evita gastar cuota y errores 429):
 *  - por proyecto: p. ej. YouTube 100 subidas por día en todo Plannio
 *  - por cuenta:   p. ej. TikTok unas 15 publicaciones por cuenta y día
 * Los límites vienen de platform_integrations (panel «Integraciones»).
 */
final class PlatformRateLimiter
{
    public function __construct(private readonly CounterStore $store) {}

    /**
     * Reserva un cupo o lanza RateLimitedException con la espera hasta el día siguiente (UTC).
     */
    public function reserve(string $platform, string $externalAccountId, ?int $projectDailyLimit, ?int $accountDailyLimit, \DateTimeImmutable $now): void
    {
        $day = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
        $projectKey = "pub:$platform:$day";
        $accountKey = "pub:$platform:$externalAccountId:$day";
        $untilTomorrow = (int) ((new \DateTimeImmutable("$day +1 day", new \DateTimeZone('UTC')))->getTimestamp() - $now->getTimestamp());

        if ($projectDailyLimit !== null && $this->store->get($projectKey) >= $projectDailyLimit) {
            throw new RateLimitedException("Se alcanzó el tope diario de $platform para todo Plannio ($projectDailyLimit).", max(60, $untilTomorrow), null);
        }
        if ($accountDailyLimit !== null && $this->store->get($accountKey) >= $accountDailyLimit) {
            throw new RateLimitedException("Se alcanzó el tope diario de $platform para esta cuenta ($accountDailyLimit).", max(60, $untilTomorrow), null);
        }
        $this->store->increment($projectKey, 172800);
        $this->store->increment($accountKey, 172800);
    }
}
