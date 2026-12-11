<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests\RateLimit;

use Inisiatif\WhatsappQontakPhp\RateLimit\CounterStore;

final class ArrayCounterStore implements CounterStore
{
    /**
     * @var array<string, int>
     */
    public array $values = [];

    public function add(string $key, int $value, int $ttlSeconds): bool
    {
        if (\array_key_exists($key, $this->values)) {
            return false;
        }

        $this->values[$key] = $value;

        return true;
    }

    public function increment(string $key): int
    {
        return $this->values[$key] = ($this->values[$key] ?? 0) + 1;
    }

    public function get(string $key): ?int
    {
        return $this->values[$key] ?? null;
    }

    public function put(string $key, int $value, int $ttlSeconds): void
    {
        $this->values[$key] = $value;
    }
}
