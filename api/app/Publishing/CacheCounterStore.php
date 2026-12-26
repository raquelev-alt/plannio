<?php

namespace App\Publishing;

use Illuminate\Support\Facades\Cache;

/** Contadores de topes diarios por red sobre la caché (Redis en producción). */
final class CacheCounterStore implements CounterStore
{
    public function get(string $key): int
    {
        return (int) Cache::get('plannio:counter:'.$key, 0);
    }

    public function increment(string $key, int $ttlSeconds): int
    {
        $k = 'plannio:counter:'.$key;
        Cache::add($k, 0, $ttlSeconds);

        return (int) Cache::increment($k);
    }
}
