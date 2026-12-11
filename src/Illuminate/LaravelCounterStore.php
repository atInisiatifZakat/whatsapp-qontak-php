<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

use Inisiatif\WhatsappQontakPhp\RateLimit\CounterStore;

/**
 * CounterStore on a Laravel cache store (Illuminate\Contracts\Cache\Repository).
 *
 * Use a store with atomic increments shared by every worker: redis, database or memcached. The file and array
 * stores only work for a single process.
 *
 * @psalm-suppress MixedMethodCall, MixedReturnStatement, MixedAssignment the package does not depend on illuminate/cache
 */
final class LaravelCounterStore implements CounterStore
{
    /**
     * @param object $cache Illuminate\Contracts\Cache\Repository
     */
    public function __construct(
        private object $cache
    ) {
    }

    public function add(string $key, int $value, int $ttlSeconds): bool
    {
        return (bool) $this->cache->add($key, $value, $ttlSeconds);
    }

    public function increment(string $key): int
    {
        return (int) $this->cache->increment($key);
    }

    public function get(string $key): ?int
    {
        $value = $this->cache->get($key);

        return \is_numeric($value) ? (int) $value : null;
    }

    public function put(string $key, int $value, int $ttlSeconds): void
    {
        $this->cache->put($key, $value, $ttlSeconds);
    }
}
