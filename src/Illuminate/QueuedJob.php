<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

/**
 * Typed wrapper around Laravel's queue job, so this package does not depend on illuminate/queue.
 *
 * @internal
 */
final class QueuedJob
{
    public function __construct(
        private object $job
    ) {
    }

    public function release(int $delay): void
    {
        /** @psalm-suppress MixedMethodCall checked with is_callable() by QontakChannel */
        $this->job->release($delay);
    }
}
