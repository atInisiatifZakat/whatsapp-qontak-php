<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

use Closure;
use Inisiatif\WhatsappQontakPhp\RateLimit\Throttle;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;

/**
 * Laravel job middleware that keeps Qontak sends under the rate limit and waits out a 429 on the queue.
 *
 * - Before the job runs: when a Throttle is registered with useThrottle() and the budget is used up (or a 429
 *   pause is active), the job is released without calling Qontak.
 * - When Qontak still answers 429: every worker of the application is paused through the Throttle, and the job is
 *   released for the announced delay plus a margin instead of failing.
 *
 * Works for queued jobs and for queued notifications (Laravel runs a notification's middleware() on the
 * SendQueuedNotifications job). Every other exception is rethrown.
 */
final class ReleaseOnRateLimit
{
    /**
     * Seconds added on top of the announced reset, so the job does not wake up right at the edge.
     */
    public const MARGIN_SECONDS = 2;

    /**
     * @var (Closure(): ?Throttle)|null
     */
    private static ?Closure $throttleResolver = null;

    public function __construct(
        private int $fallbackSeconds = 30,
        private bool $bulk = false,
    ) {
    }

    /**
     * Registers the application's Throttle, e.g. in a service provider. A closure, because the middleware is
     * serialized with the job and must not carry the cache connection.
     *
     * @param (Closure(): ?Throttle)|null $resolver
     */
    public static function useThrottle(?Closure $resolver): void
    {
        self::$throttleResolver = $resolver;
    }

    /**
     * @param object $job a queued job using Laravel's InteractsWithQueue
     *
     * @return mixed
     */
    public function handle(object $job, Closure $next)
    {
        $throttle = self::$throttleResolver !== null ? (self::$throttleResolver)() : null;
        $wait = $throttle?->acquire($this->bulk);

        if ($wait !== null) {
            (new QueuedJob($job))->release($wait + $this->jitter());

            return null;
        }

        try {
            return $next($job);
        } catch (RateLimitException $e) {
            $delay = $this->delayFor($e);

            $throttle?->pause($delay);
            (new QueuedJob($job))->release($delay + $this->jitter());

            return null;
        }
    }

    public function delayFor(RateLimitException $e): int
    {
        return ($e->getRetryAfter() ?? $this->fallbackSeconds) + self::MARGIN_SECONDS;
    }

    public function isBulk(): bool
    {
        return $this->bulk;
    }

    /**
     * Spreads released jobs over a few seconds, so they do not all wake up in the same window.
     */
    private function jitter(): int
    {
        return \random_int(0, $this->bulk ? 5 : 1);
    }
}
