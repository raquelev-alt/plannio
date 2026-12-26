<?php

namespace App\Publishing;

final class InMemoryCounterStore implements CounterStore
{
    private array $data = [];

    public function get(string $key): int
    {
        return $this->data[$key] ?? 0;
    }

    public function increment(string $key, int $ttlSeconds): int
    {
        return $this->data[$key] = ($this->data[$key] ?? 0) + 1;
    }
}
