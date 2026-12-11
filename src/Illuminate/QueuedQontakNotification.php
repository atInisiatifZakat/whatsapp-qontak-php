<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * For a queued Qontak notification: wait out a 429 on the queue, but never repeat a send that failed for another
 * reason, because the broadcast endpoint is not idempotent.
 *
 * Use it next to Laravel's Queueable trait. Implement QontakBulkNotification for bulk sends. Override retryUntil()
 * to change how long the job may wait for the rate limit.
 */
trait QueuedQontakNotification
{
    /**
     * The first exception fails the job. Releases after a 429 or by the throttle are not exceptions.
     */
    public int $maxExceptions = 1;

    /**
     * Called by Laravel with the notifiable and channel when the notification is queued.
     *
     * @param mixed $notifiable
     *
     * @psalm-suppress PossiblyUnusedParam
     */
    public function middleware($notifiable = null, ?string $channel = null): array
    {
        // Laravel queues one job per channel: throttle only the Qontak one, not mail or SMS.
        if ($channel !== null && $channel !== QontakChannel::class) {
            return [];
        }

        $fallback = $this instanceof QontakShouldDelay ? $this->getReleaseDelay() : 30;

        return [new ReleaseOnRateLimit($fallback, $this instanceof QontakBulkNotification)];
    }

    public function retryUntil(): DateTimeInterface
    {
        return new DateTimeImmutable('+6 hours');
    }
}
