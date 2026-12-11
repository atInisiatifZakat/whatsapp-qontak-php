<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

use Inisiatif\WhatsappQontakPhp\Response;
use Inisiatif\WhatsappQontakPhp\ClientInterface;
use Inisiatif\WhatsappQontakPhp\RateLimit\RateLimit;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;
use Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException;

final class QontakChannel
{
    /**
     * Seconds added on top of the announced reset, so the job does not wake up right at the edge.
     */
    private const RELEASE_MARGIN = 2;

    public function __construct(
        private ClientInterface $client
    ) {
    }

    /**
     * Returns the Qontak response, which Laravel passes to the NotificationSent event: listen to it to store the
     * message id. Null when the job was released after a 429.
     *
     * @param mixed $notifiable
     */
    public function send($notifiable, QontakNotification $notification): ?Response
    {
        $envelope = $notification->toQontak($notifiable);

        try {
            return $this->client->send($envelope->getTemplateId(), $envelope->getChannelId(), $envelope->getMessage());
        } catch (ClientSendingException $e) {
            $job = $this->queuedJob($notification);

            if ($e->getCode() !== 429 || $job === null) {
                throw $e;
            }

            $job->release($this->releaseDelay($notification, $e));

            return null;
        }
    }

    /**
     * The queue job, set by Laravel's InteractsWithQueue when the notification is queued.
     */
    private function queuedJob(QontakNotification $notification): ?QueuedJob
    {
        if (! \property_exists($notification, 'job')) {
            return null;
        }

        /**
         * @psalm-suppress NoInterfaceProperties
         * @var mixed $job
         */
        $job = $notification->job;

        return \is_object($job) && \is_callable([$job, 'release']) ? new QueuedJob($job) : null;
    }

    private function releaseDelay(QontakNotification $notification, ClientSendingException $e): int
    {
        $retryAfter = $e instanceof RateLimitException
            ? $e->getRetryAfter()
            : RateLimit::fromBody($e->getMessage())->getRetryAfter();

        $fallback = $notification instanceof QontakShouldDelay ? $notification->getReleaseDelay() : 0;

        return \max(self::RELEASE_MARGIN, ($retryAfter ?? $fallback) + self::RELEASE_MARGIN);
    }
}
