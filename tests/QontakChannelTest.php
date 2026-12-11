<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests;

use Mockery;
use stdClass;
use Mockery\MockInterface;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Nyholm\Psr7\Response as HttpResponse;
use PHPUnit\Framework\TestCase;
use Inisiatif\WhatsappQontakPhp\Response;
use Inisiatif\WhatsappQontakPhp\ClientInterface;
use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Message\Receiver;
use Inisiatif\WhatsappQontakPhp\Illuminate\Envelope;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakChannel;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakShouldDelay;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakNotification;
use Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException;

final class QontakChannelTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_it_sends_message_successfully(): void
    {
        $envelope = $this->envelope();

        $client = Mockery::mock(ClientInterface::class);
        $client->expects('send')
            ->with('template-id', 'channel-id', $envelope->getMessage())
            ->andReturn(new Response('messageId', 'Foo bar'));

        $response = (new QontakChannel($client))->send(new stdClass(), $this->notification($envelope));

        $this->assertSame('messageId', $response?->getMessageId(), 'returned for Laravel NotificationSent');
    }

    public function test_it_releases_job_using_rate_limit_exception(): void
    {
        $exception = RateLimitException::fromResponse(new HttpResponse(429, [
            'Retry-After' => '10',
        ], '{}'));

        $job = Mockery::mock(stdClass::class);
        // retry after + 2 seconds margin
        $job->expects('release')->with(12);

        $this->channelThrowing($exception)->send(new stdClass(), $this->notification($this->envelope(), $job));
    }

    public function test_it_releases_job_from_legacy_body_of_plain_exception(): void
    {
        // Other ClientInterface implementations may still throw a plain ClientSendingException.
        $body = (string) \json_encode([
            'status' => 'error',
            'error' => [
                'code' => 429,
                'messages' => [
                    'Too many requests',
                    'organization_id: 01c228aa-381d-4b88-a0e4-8bb0ef10c7fe',
                    'rate_limit_limit: 100',
                    'rate_limit_remaining: 0',
                    'rate_limit_reset: 10',
                ],
            ],
        ]);

        $job = Mockery::mock(stdClass::class);
        $job->expects('release')->with(12);

        $this->channelThrowing(new ClientSendingException($body, 429))
            ->send(new stdClass(), $this->notification($this->envelope(), $job));
    }

    public function test_it_uses_notification_delay_when_reset_is_unknown(): void
    {
        $job = Mockery::mock(stdClass::class);
        $job->expects('release')->with(32);

        $notification = new class($this->envelope(), $job) implements QontakNotification, QontakShouldDelay {
            public function __construct(
                private Envelope $envelope,
                public ?object $job
            ) {
            }

            public function toQontak($notifiable): Envelope
            {
                return $this->envelope;
            }

            public function getReleaseDelay(): int
            {
                return 30;
            }
        };

        $this->channelThrowing(RateLimitException::fromResponse(new HttpResponse(429)))->send(new stdClass(), $notification);
    }

    public function test_it_rethrows_rate_limit_when_not_queued(): void
    {
        $this->expectException(RateLimitException::class);

        $this->channelThrowing(RateLimitException::fromResponse(new HttpResponse(429)))
            ->send(new stdClass(), $this->notification($this->envelope()));
    }

    public function test_it_rethrows_other_errors(): void
    {
        $job = Mockery::mock(stdClass::class);
        $job->expects('release')->never();

        $this->expectException(ClientSendingException::class);
        $this->expectExceptionCode(422);

        $this->channelThrowing(new ClientSendingException('invalid', 422))
            ->send(new stdClass(), $this->notification($this->envelope(), $job));
    }

    private function channelThrowing(ClientSendingException $exception): QontakChannel
    {
        $client = Mockery::mock(ClientInterface::class);
        $client->expects('send')->andThrow($exception);

        return new QontakChannel($client);
    }

    private function envelope(): Envelope
    {
        return new Envelope('template-id', 'channel-id', new Message(new Receiver('+628000000000', 'Foo bar')));
    }

    /**
     * @return QontakNotification&MockInterface
     */
    private function notification(Envelope $envelope, ?object $job = null): QontakNotification
    {
        $notification = Mockery::mock(QontakNotification::class);
        $notification->shouldReceive('toQontak')->andReturn($envelope);
        $notification->job = $job;

        return $notification;
    }
}
