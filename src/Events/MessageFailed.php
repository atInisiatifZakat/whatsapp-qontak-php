<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Events;

use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException;

/**
 * Dispatched once, right before send() throws.
 */
final class MessageFailed extends MessageEvent
{
    public function __construct(
        string $templateId,
        string $channelId,
        Message $message,
        int $attempt,
        private ClientSendingException $exception,
        private float $durationMs,
    ) {
        parent::__construct($templateId, $channelId, $message, $attempt);
    }

    public function getException(): ClientSendingException
    {
        return $this->exception;
    }

    public function getDurationMs(): float
    {
        return $this->durationMs;
    }
}
