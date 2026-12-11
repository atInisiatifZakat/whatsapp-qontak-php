<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Events;

use Inisiatif\WhatsappQontakPhp\Response;
use Inisiatif\WhatsappQontakPhp\Message\Message;

final class MessageSent extends MessageEvent
{
    public function __construct(
        string $templateId,
        string $channelId,
        Message $message,
        int $attempt,
        private Response $response,
        private float $durationMs,
    ) {
        parent::__construct($templateId, $channelId, $message, $attempt);
    }

    public function getResponse(): Response
    {
        return $this->response;
    }

    /**
     * Total time spent in send(), including retries, in milliseconds.
     */
    public function getDurationMs(): float
    {
        return $this->durationMs;
    }
}
