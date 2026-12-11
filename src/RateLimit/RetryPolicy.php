<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\RateLimit;

use Webmozart\Assert\Assert;

/**
 * Decides whether a rate limited (429) request is retried in process.
 *
 * Only 429 is retried: the request was rejected before processing. Server errors (5xx) are never retried,
 * because the broadcast endpoint is not idempotent and a retry could send the message twice.
 */
final class RetryPolicy
{
    public function __construct(
        private int $maxRetries = 0,
        private int $maxDelaySeconds = 10,
        private int $baseDelaySeconds = 1,
    ) {
        Assert::greaterThanEq($maxRetries, 0);
        Assert::greaterThanEq($maxDelaySeconds, 0);
        Assert::greaterThanEq($baseDelaySeconds, 0);
    }

    /**
     * No in-process retry: a 429 is thrown immediately (queue workers should release the job instead).
     */
    public static function none(): self
    {
        return new self(0);
    }

    /**
     * Seconds to sleep before the next attempt, or null to give up and throw.
     *
     * @param int $attempt number of attempts already made (1 after the first request)
     * @param int|null $retryAfter delay announced by the API
     */
    public function delayFor(int $attempt, ?int $retryAfter): ?int
    {
        if ($attempt > $this->maxRetries) {
            return null;
        }

        $delay = $retryAfter ?? $this->baseDelaySeconds * (2 ** ($attempt - 1));

        return $delay > $this->maxDelaySeconds ? null : \max(0, $delay);
    }

    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }
}
