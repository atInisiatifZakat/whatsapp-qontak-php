<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests\Illuminate;

use Mockery;
use RuntimeException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Nyholm\Psr7\Response as HttpResponse;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakShouldDelay;
use Inisiatif\WhatsappQontakPhp\Illuminate\ReleaseOnRateLimit;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakChannel;
use Inisiatif\WhatsappQontakPhp\Illuminate\QueuedQontakNotification;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakBulkNotification;
use Inisiatif\WhatsappQontakPhp\RateLimit\Throttle;
use Inisiatif\WhatsappQontakPhp\Tests\RateLimit\ArrayCounterStore;

final class ReleaseOnRateLimitTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected function tearDown(): void
    {
        ReleaseOnRateLimit::useThrottle(null);

        parent::tearDown();
    }

    public function test_job_is_released_for_the_announced_delay_plus_margin(): void
    {
        $job = Mockery::mock(JobStub::class);
        $job->shouldReceive('release')->once()->with(Mockery::anyOf(9, 10));

        $result = (new ReleaseOnRateLimit())->handle($job, fn () => throw $this->rateLimit([
            'Retry-After' => '7',
        ]));

        $this->assertNull($result);
    }

    public function test_qontak_body_with_reset_zero_waits_only_the_margin(): void
    {
        $body = '{"status":"error","error":{"code":429,"messages":["Too many requests","organization_id: x","rate_limit_limit: 100","rate_limit_remaining: 0","rate_limit_reset: 0"]}}';
        $e = RateLimitException::fromResponse(new HttpResponse(429, [], $body));

        $this->assertSame(100, $e->getRateLimit()->getLimit());
        $this->assertSame(2, (new ReleaseOnRateLimit())->delayFor($e));
    }

    public function test_job_is_released_for_the_fallback_when_qontak_gives_no_delay(): void
    {
        $job = Mockery::mock(JobStub::class);
        $job->shouldReceive('release')->once()->with(Mockery::anyOf(12, 13));

        (new ReleaseOnRateLimit(10))->handle($job, fn () => throw $this->rateLimit());
    }

    public function test_result_of_the_job_is_returned(): void
    {
        $job = Mockery::mock(JobStub::class);
        $job->shouldNotReceive('release');

        $this->assertSame('done', (new ReleaseOnRateLimit())->handle($job, fn () => 'done'));
    }

    public function test_other_errors_are_rethrown(): void
    {
        $job = Mockery::mock(JobStub::class);
        $job->shouldNotReceive('release');

        $this->expectException(RuntimeException::class);

        (new ReleaseOnRateLimit())->handle($job, fn () => throw new RuntimeException('boom'));
    }

    public function test_trait_fails_on_the_first_error_and_waits_out_429_for_an_hour(): void
    {
        $notification = new class() {
            use QueuedQontakNotification;
        };

        $middleware = $notification->middleware(null, QontakChannel::class);

        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(ReleaseOnRateLimit::class, $middleware[0]);
        $this->assertSame(32, $middleware[0]->delayFor($this->rateLimit()));
        $this->assertSame(1, $notification->maxExceptions);
        $this->assertGreaterThan(new DateTimeImmutable('+5 hours'), $notification->retryUntil());
        $this->assertFalse($middleware[0]->isBulk());
    }

    public function test_other_channels_of_the_notification_are_not_throttled(): void
    {
        $notification = new class() {
            use QueuedQontakNotification;
        };

        $this->assertSame([], $notification->middleware(null, 'mail'));
    }

    public function test_bulk_notification_gets_a_bulk_middleware(): void
    {
        $notification = new class() implements QontakBulkNotification {
            use QueuedQontakNotification;
        };

        $this->assertTrue($notification->middleware()[0]->isBulk());
    }

    public function test_job_is_released_without_calling_qontak_when_the_budget_is_used_up(): void
    {
        $store = new ArrayCounterStore();
        ReleaseOnRateLimit::useThrottle(fn () => new Throttle($store, 1));

        $sent = 0;
        $send = function () use (&$sent) {
            $sent++;

            return 'sent';
        };

        $first = Mockery::mock(JobStub::class);
        $first->shouldNotReceive('release');
        $this->assertSame('sent', (new ReleaseOnRateLimit())->handle($first, $send));

        $second = Mockery::mock(JobStub::class);
        $second->shouldReceive('release')->once()->with(Mockery::on(fn (int $d): bool => $d >= 1 && $d <= 2));
        $this->assertNull((new ReleaseOnRateLimit())->handle($second, $send));

        $this->assertSame(1, $sent);
    }

    public function test_429_pauses_every_worker_of_the_application(): void
    {
        $store = new ArrayCounterStore();
        ReleaseOnRateLimit::useThrottle(fn () => new Throttle($store, 100));

        $limited = Mockery::mock(JobStub::class);
        $limited->shouldReceive('release')->once();
        (new ReleaseOnRateLimit())->handle($limited, fn () => throw $this->rateLimit([
            'Retry-After' => '10',
        ]));

        $other = Mockery::mock(JobStub::class);
        $other->shouldReceive('release')->once()->with(Mockery::on(fn (int $d): bool => $d >= 11 && $d <= 13));
        (new ReleaseOnRateLimit())->handle($other, fn () => $this->fail('Qontak must not be called while paused'));
    }

    public function test_trait_uses_the_release_delay_of_the_notification_as_fallback(): void
    {
        $notification = new class() implements QontakShouldDelay {
            use QueuedQontakNotification;

            public function getReleaseDelay(): int
            {
                return 5;
            }
        };

        $this->assertSame(7, $notification->middleware()[0]->delayFor($this->rateLimit()));
    }

    /**
     * @param array<string, string> $headers
     */
    private function rateLimit(array $headers = []): RateLimitException
    {
        return RateLimitException::fromResponse(new HttpResponse(429, $headers, '{"status":"error"}'));
    }
}

class JobStub
{
    public function release(int $delay): void
    {
    }
}
