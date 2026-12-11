<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Exceptions;

use Psr\Http\Message\ResponseInterface;
use Inisiatif\WhatsappQontakPhp\RateLimit\RateLimit;

/**
 * Thrown on HTTP 429. Code stays 429, so existing `catch (ClientSendingException)` handlers keep working.
 */
final class RateLimitException extends ClientSendingException
{
    public function __construct(
        string $message,
        private RateLimit $rateLimit,
        ?ResponseInterface $response = null
    ) {
        parent::__construct($message, 429, null, $response);
    }

    public static function fromResponse(ResponseInterface $response): self
    {
        $body = (string) $response->getBody();

        return new self($body, RateLimit::fromResponse($response, $body), $response);
    }

    public function getRateLimit(): RateLimit
    {
        return $this->rateLimit;
    }

    /**
     * Seconds to wait before the next request, null when the API did not tell.
     */
    public function getRetryAfter(): ?int
    {
        return $this->rateLimit->getRetryAfter();
    }
}
