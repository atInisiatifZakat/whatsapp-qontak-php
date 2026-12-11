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
use Inisiatif\WhatsappQontakPhp\Illuminate\QueuedQontakNotification;

final class ReleaseOnRateLimitTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_job_is_released_for_the_announced_delay_plus_margin(): void
    {
        $job = Mockery::mock(JobStub::class);
        $job->shouldReceive('release')->once()->with(9);

        $result = (new ReleaseOnRateLimit())->handle($job, fn () => throw $this->rateLimit([
            'Retry-After' => '7',
        ]));

        $this->assertNull($result);
    }

    public function test_job_is_released_for_the_fallback_when_qontak_gives_no_delay(): void
    {
        $job = Mockery::mock(JobStub::class);
        $job->shouldReceive('release')->once()->with(12);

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

        $middleware = $notification->middleware(null, 'qontak');

        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(ReleaseOnRateLimit::class, $middleware[0]);
        $this->assertSame(32, $middleware[0]->delayFor($this->rateLimit()));
        $this->assertSame(1, $notification->maxExceptions);
        $this->assertGreaterThan(new DateTimeImmutable('+59 minutes'), $notification->retryUntil());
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
