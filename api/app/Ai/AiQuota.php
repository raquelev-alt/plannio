<?php

namespace App\Ai;

/** Cuota de análisis por marca y mes (4 por defecto, según el plan). */
final class AiQuota
{
    public function __construct(private readonly int $perBrandPerMonth = 4) {}

    public function remaining(int $usedThisMonth): int
    {
        return max(0, $this->perBrandPerMonth - $usedThisMonth);
    }

    public function canRun(int $usedThisMonth, bool $countsToQuota = true): bool
    {
        return !$countsToQuota || $usedThisMonth < $this->perBrandPerMonth;
    }

    /** Fecha en que se renueva la cuota (primer día del mes siguiente, zona de la agencia). */
    public function renewsOn(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify('first day of next month')->setTime(0, 0);
    }
}
