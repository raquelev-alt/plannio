<?php

namespace App\Publishing;

/** Contador por clave y día. En producción: Redis (INCR + EXPIRE). En pruebas: memoria. */
interface CounterStore
{
    public function get(string $key): int;
    public function increment(string $key, int $ttlSeconds): int;
}
