<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\RateLimit;

/**
 * Storage for Throttle counters. increment() must be atomic across processes (Redis, database, memcached),
 * otherwise workers running in parallel can go over the limit.
 */
interface CounterStore
{
    /**
     * Store the value only when the key does not exist yet.
     */
    public function add(string $key, int $value, int $ttlSeconds): bool;

    public function increment(string $key): int;

    public function get(string $key): ?int;

    public function put(string $key, int $value, int $ttlSeconds): void;
}
