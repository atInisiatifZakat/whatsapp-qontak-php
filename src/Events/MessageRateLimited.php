<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Events;

use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\RateLimit\RateLimit;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;

/**
 * Dispatched on every 429, whether or not the client retries.
 */
final class MessageRateLimited extends MessageEvent
{
    public function __construct(
        string $templateId,
        string $channelId,
        Message $message,
        int $attempt,
        private RateLimitException $exception,
        private ?int $retryInSeconds,
    ) {
        parent::__construct($templateId, $channelId, $message, $attempt);
    }

    public function getException(): RateLimitException
    {
        return $this->exception;
    }

    public function getRateLimit(): RateLimit
    {
        return $this->exception->getRateLimit();
    }

    public function willRetry(): bool
    {
        return $this->retryInSeconds !== null;
    }

    /**
     * Seconds the client sleeps before retrying, null when it gives up.
     */
    public function getRetryInSeconds(): ?int
    {
        return $this->retryInSeconds;
    }
}
