<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Events;

use Closure;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Bridges any dispatcher that is not PSR-14 (e.g. Laravel):
 *
 *     new CallableEventDispatcher(fn (object $event) => event($event));
 */
final class CallableEventDispatcher implements EventDispatcherInterface
{
    /**
     * @param Closure(object): mixed $listener
     */
    public function __construct(
        private Closure $listener
    ) {
    }

    public function dispatch(object $event): object
    {
        ($this->listener)($event);

        return $event;
    }
}
