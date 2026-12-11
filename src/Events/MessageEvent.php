<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Events;

use Inisiatif\WhatsappQontakPhp\Message\Message;

/**
 * Common data of every event dispatched while sending a message.
 */
abstract class MessageEvent
{
    public function __construct(
        private string $templateId,
        private string $channelId,
        private Message $message,
        private int $attempt,
    ) {
    }

    public function getTemplateId(): string
    {
        return $this->templateId;
    }

    public function getChannelId(): string
    {
        return $this->channelId;
    }

    public function getMessage(): Message
    {
        return $this->message;
    }

    /**
     * 1 for the first request, incremented on every in-process retry.
     */
    public function getAttempt(): int
    {
        return $this->attempt;
    }
}
