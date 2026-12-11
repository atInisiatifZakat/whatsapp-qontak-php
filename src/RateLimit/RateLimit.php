<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\RateLimit;

use Psr\Http\Message\ResponseInterface;

/**
 * Rate limit information read from a Qontak / Mekari API response.
 *
 * The gateway headers are not documented, so this reads every common convention, in order:
 *  1. `Retry-After` (seconds or HTTP date)
 *  2. `RateLimit-*` (IETF draft) and `X-RateLimit-*` (including Kong `X-RateLimit-*-Minute` style)
 *  3. legacy Qontak body: `{"error": {"messages": ["rate_limit_reset: 10", ...]}}`
 */
final class RateLimit
{
    /**
     * Values above this are treated as a unix timestamp instead of a number of seconds.
     */
    private const EPOCH_THRESHOLD = 1_000_000_000;

    public function __construct(
        private ?int $limit = null,
        private ?int $remaining = null,
        private ?int $retryAfter = null,
    ) {
    }

    public static function fromResponse(ResponseInterface $response, ?string $body = null, ?int $now = null): self
    {
        $now ??= \time();
        $fromBody = self::fromBody($body ?? (string) $response->getBody());

        $retryAfter = self::parseRetryAfter($response->getHeaderLine('Retry-After'), $now)
            ?? self::parseReset(self::header($response, ['RateLimit-Reset', 'X-RateLimit-Reset']), $now)
            ?? $fromBody->getRetryAfter();

        return new self(
            self::leadingInt(self::header($response, ['RateLimit-Limit', 'X-RateLimit-Limit'], 'x-ratelimit-limit-')) ?? $fromBody->getLimit(),
            self::leadingInt(self::header($response, ['RateLimit-Remaining', 'X-RateLimit-Remaining'], 'x-ratelimit-remaining-')) ?? $fromBody->getRemaining(),
            $retryAfter,
        );
    }

    /**
     * Parse the legacy Qontak error body, where values are sent as "key: value" strings.
     */
    public static function fromBody(string $body): self
    {
        $values = [];

        foreach (self::errorMessages($body) as $message) {
            if (\preg_match('/^\s*(rate_limit_[a-z]+)\s*:\s*(-?\d+)/', $message, $match) === 1) {
                $values[$match[1]] = (int) $match[2];
            }
        }

        return new self(
            $values['rate_limit_limit'] ?? null,
            $values['rate_limit_remaining'] ?? null,
            $values['rate_limit_reset'] ?? null,
        );
    }

    public function getLimit(): ?int
    {
        return $this->limit;
    }

    public function getRemaining(): ?int
    {
        return $this->remaining;
    }

    /**
     * Seconds to wait before retrying, never negative. Null when unknown.
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter === null ? null : \max(0, $this->retryAfter);
    }

    /**
     * @return string[] the "error.messages" strings of a Qontak error body
     */
    private static function errorMessages(string $body): array
    {
        /** @var mixed $decoded */
        $decoded = \json_decode($body, true);

        /** @var mixed $error */
        $error = \is_array($decoded) ? ($decoded['error'] ?? null) : null;

        /** @var mixed $messages */
        $messages = \is_array($error) ? ($error['messages'] ?? null) : null;

        if (! \is_array($messages)) {
            return [];
        }

        $strings = [];

        /** @var mixed $message */
        foreach ($messages as $message) {
            if (\is_string($message)) {
                $strings[] = $message;
            }
        }

        return $strings;
    }

    /**
     * @param string[] $names exact header names, first non empty wins
     * @param string|null $prefix fallback: first header starting with this (lower case) prefix
     */
    private static function header(ResponseInterface $response, array $names, ?string $prefix = null): string
    {
        foreach ($names as $name) {
            $value = $response->getHeaderLine($name);

            if ($value !== '') {
                return $value;
            }
        }

        if ($prefix !== null) {
            foreach (\array_keys($response->getHeaders()) as $name) {
                if (\str_starts_with(\strtolower((string) $name), $prefix)) {
                    return $response->getHeaderLine((string) $name);
                }
            }
        }

        return '';
    }

    private static function parseRetryAfter(string $value, int $now): ?int
    {
        if ($value === '') {
            return null;
        }

        if (\is_numeric($value)) {
            return (int) $value;
        }

        $timestamp = \strtotime($value);

        return $timestamp === false ? null : $timestamp - $now;
    }

    private static function parseReset(string $value, int $now): ?int
    {
        $reset = self::leadingInt($value);

        if ($reset === null) {
            return null;
        }

        return $reset > self::EPOCH_THRESHOLD ? $reset - $now : $reset;
    }

    /**
     * "100" => 100, "100, 100;w=60" => 100
     */
    private static function leadingInt(string $value): ?int
    {
        return \preg_match('/^\s*(-?\d+)/', $value, $match) === 1 ? (int) $match[1] : null;
    }
}
