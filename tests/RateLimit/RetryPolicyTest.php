<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests\RateLimit;

use PHPUnit\Framework\TestCase;
use Inisiatif\WhatsappQontakPhp\RateLimit\RetryPolicy;

final class RetryPolicyTest extends TestCase
{
    public function test_none_never_retries(): void
    {
        $this->assertNull(RetryPolicy::none()->delayFor(1, 1));
    }

    public function test_uses_announced_delay_within_budget(): void
    {
        $policy = new RetryPolicy(maxRetries: 2, maxDelaySeconds: 10);

        $this->assertSame(4, $policy->delayFor(1, 4));
        $this->assertSame(4, $policy->delayFor(2, 4));
        $this->assertNull($policy->delayFor(3, 4));
    }

    public function test_gives_up_when_announced_delay_is_too_long(): void
    {
        $policy = new RetryPolicy(maxRetries: 3, maxDelaySeconds: 10);

        $this->assertNull($policy->delayFor(1, 60));
    }

    public function test_exponential_backoff_when_delay_unknown(): void
    {
        $policy = new RetryPolicy(maxRetries: 5, maxDelaySeconds: 10, baseDelaySeconds: 1);

        $this->assertSame(1, $policy->delayFor(1, null));
        $this->assertSame(2, $policy->delayFor(2, null));
        $this->assertSame(4, $policy->delayFor(3, null));
        $this->assertSame(8, $policy->delayFor(4, null));
        $this->assertNull($policy->delayFor(5, null));
    }
}
