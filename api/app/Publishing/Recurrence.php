<?php

namespace App\Publishing;

use DateTimeImmutable;

/** PUB-01 · Cuándo toca la siguiente repetición, en la zona horaria de la marca (la hora local no cambia). */
final class Recurrence
{
    public static function next(DateTimeImmutable $from, string $frequency, int $everyN = 1, ?int $monthday = null): DateTimeImmutable
    {
        if ($frequency === 'weekly') {
            return $from->modify('+'.(7 * $everyN).' days');
        }
        $month = $from->modify('first day of this month')->modify("+$everyN months");
        // Un «día 31» cae el último día en los meses más cortos.
        $day = min($monthday ?? (int) $from->format('j'), (int) $month->format('t'));

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day);
    }
}
