<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\RateLimit;

use Closure;
use Webmozart\Assert\Assert;

/**
 * Keeps an application under its share of the Qontak rate limit, before Qontak has to answer 429.
 *
 * - Fixed window: at most `limit` sends per `windowSeconds`, counted in a shared CounterStore so every worker of
 *   the application uses the same budget.
 * - Bulk sends (recaps, mass notifications) may only use `bulkShare` of that budget, so transactional messages
 *   always find room.
 * - After a real 429, pause() stops every worker of the application until Qontak resets.
 *
 * The limit is per application: when several applications share one Qontak account, give each one a share whose
 * sum stays under the account limit.
 */
final class Throttle
{
    /**
     * @var Closure(): int
     */
    private Closure $clock;

    /**
     * @param (Closure(): int)|null $clock unix time, for tests
     */
    public function __construct(
        private CounterStore $store,
        private int $limit,
        private int $windowSeconds = 1,
        private float $bulkShare = 0.5,
        private string $prefix = 'qontak-throttle',
        ?Closure $clock = null,
    ) {
        Assert::greaterThan($limit, 0);
        Assert::greaterThan($windowSeconds, 0);
        Assert::range($bulkShare, 0.0, 1.0);

        $this->clock = $clock ?? static fn (): int => \time();
    }

    /**
     * Keys: rate_limit (required), rate_limit_window, bulk_share, prefix.
     */
    public static function fromArray(CounterStore $store, array $config): self
    {
        Assert::keyExists($config, 'rate_limit');

        return new self(
            $store,
            (int) $config['rate_limit'],
            (int) ($config['rate_limit_window'] ?? 1),
            (float) ($config['bulk_share'] ?? 0.5),
            (string) ($config['prefix'] ?? 'qontak-throttle'),
        );
    }

    /**
     * Takes one send from the budget.
     *
     * @return int|null null when the message may be sent now, otherwise seconds to wait
     */
    public function acquire(bool $bulk = false): ?int
    {
        $paused = $this->pausedFor();

        if ($paused !== null) {
            return $paused;
        }

        if ($bulk && $this->hit('bulk') > $this->bulkLimit()) {
            return $this->untilNextWindow();
        }

        if ($this->hit('all') > $this->limit) {
            return $this->untilNextWindow();
        }

        return null;
    }

    /**
     * Stops every send of the application for the given seconds, e.g. after Qontak answered 429.
     */
    public function pause(int $seconds): void
    {
        $until = ($this->clock)() + \max(1, $seconds);

        if ($until > ($this->store->get($this->key('pause')) ?? 0)) {
            $this->store->put($this->key('pause'), $until, \max(1, $seconds) + 1);
        }
    }

    /**
     * @return int|null seconds left of the current pause, null when not paused
     */
    public function pausedFor(): ?int
    {
        $left = ($this->store->get($this->key('pause')) ?? 0) - ($this->clock)();

        return $left > 0 ? $left : null;
    }

    public function bulkLimit(): int
    {
        return \max(1, (int) \floor($this->limit * $this->bulkShare));
    }

    private function hit(string $lane): int
    {
        $window = \intdiv(($this->clock)(), $this->windowSeconds);
        $key = $this->key($lane . ':' . $window);

        $this->store->add($key, 0, $this->windowSeconds * 2);

        return $this->store->increment($key);
    }

    private function untilNextWindow(): int
    {
        return $this->windowSeconds - (($this->clock)() % $this->windowSeconds);
    }

    private function key(string $suffix): string
    {
        return $this->prefix . ':' . $suffix;
    }
}
