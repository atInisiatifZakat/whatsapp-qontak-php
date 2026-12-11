<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests\RateLimit;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Inisiatif\WhatsappQontakPhp\RateLimit\RateLimit;

final class RateLimitTest extends TestCase
{
    private const NOW = 1790928000;

    public function test_reads_retry_after_seconds(): void
    {
        $rateLimit = RateLimit::fromResponse(new Response(429, [
            'Retry-After' => '7',
        ]), null, self::NOW);

        $this->assertSame(7, $rateLimit->getRetryAfter());
    }

    public function test_reads_retry_after_http_date(): void
    {
        $response = new Response(429, [
            'Retry-After' => 'Fri, 02 Oct 2026 08:00:30 GMT',
        ]);

        $this->assertSame(30, RateLimit::fromResponse($response, null, self::NOW)->getRetryAfter());
    }

    public function test_reads_ietf_rate_limit_headers(): void
    {
        $response = new Response(429, [
            'RateLimit-Limit' => '100, 100;w=60',
            'RateLimit-Remaining' => '0',
            'RateLimit-Reset' => '12',
        ]);

        $rateLimit = RateLimit::fromResponse($response, null, self::NOW);

        $this->assertSame(100, $rateLimit->getLimit());
        $this->assertSame(0, $rateLimit->getRemaining());
        $this->assertSame(12, $rateLimit->getRetryAfter());
    }

    public function test_reads_epoch_reset_and_kong_window_headers(): void
    {
        $response = new Response(429, [
            'X-RateLimit-Limit-Minute' => '60',
            'X-RateLimit-Remaining-Minute' => '0',
            'X-RateLimit-Reset' => (string) (self::NOW + 15),
        ]);

        $rateLimit = RateLimit::fromResponse($response, null, self::NOW);

        $this->assertSame(60, $rateLimit->getLimit());
        $this->assertSame(0, $rateLimit->getRemaining());
        $this->assertSame(15, $rateLimit->getRetryAfter());
    }

    public function test_falls_back_to_legacy_body(): void
    {
        $body = (string) \json_encode([
            'status' => 'error',
            'error' => [
                'code' => 429,
                'messages' => [
                    'Too many requests',
                    'rate_limit_limit: 100',
                    'rate_limit_remaining: 0',
                    'rate_limit_reset: 10',
                ],
            ],
        ]);

        $rateLimit = RateLimit::fromResponse(new Response(429, [], $body), null, self::NOW);

        $this->assertSame(100, $rateLimit->getLimit());
        $this->assertSame(0, $rateLimit->getRemaining());
        $this->assertSame(10, $rateLimit->getRetryAfter());
    }

    public function test_header_wins_over_body(): void
    {
        $body = '{"error":{"messages":["rate_limit_reset: 10"]}}';

        $rateLimit = RateLimit::fromResponse(new Response(429, [
            'Retry-After' => '3',
        ], $body), null, self::NOW);

        $this->assertSame(3, $rateLimit->getRetryAfter());
    }

    public function test_unknown_when_nothing_announced(): void
    {
        $rateLimit = RateLimit::fromResponse(new Response(429, [], 'Too Many Requests'), null, self::NOW);

        $this->assertNull($rateLimit->getRetryAfter());
        $this->assertNull($rateLimit->getLimit());
        $this->assertNull($rateLimit->getRemaining());
    }

    public function test_retry_after_in_the_past_is_zero(): void
    {
        $response = new Response(429, [
            'Retry-After' => 'Fri, 02 Oct 2026 07:59:00 GMT',
        ]);

        $this->assertSame(0, RateLimit::fromResponse($response, null, self::NOW)->getRetryAfter());
    }
}
