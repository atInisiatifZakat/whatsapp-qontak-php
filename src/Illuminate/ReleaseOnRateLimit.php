<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

use Closure;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;

/**
 * Laravel job middleware: releases the job back to the queue when Qontak answers 429, instead of failing it.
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

    public function __construct(
        private int $fallbackSeconds = 30
    ) {
    }

    /**
     * @param object $job a queued job using Laravel's InteractsWithQueue
     *
     * @return mixed
     */
    public function handle(object $job, Closure $next)
    {
        try {
            return $next($job);
        } catch (RateLimitException $e) {
            /** @psalm-suppress MixedMethodCall Laravel queued jobs expose release() */
            (new QueuedJob($job))->release($this->delayFor($e));

            return null;
        }
    }

    public function delayFor(RateLimitException $e): int
    {
        return ($e->getRetryAfter() ?? $this->fallbackSeconds) + self::MARGIN_SECONDS;
    }
}
