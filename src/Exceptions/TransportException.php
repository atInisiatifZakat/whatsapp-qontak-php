<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Exceptions;

use Psr\Http\Client\ClientExceptionInterface;

/**
 * Network level failure (DNS, timeout, connection reset, ...).
 *
 * Implements the PSR-18 interface so code catching ClientExceptionInterface keeps working.
 */
final class TransportException extends ClientSendingException implements ClientExceptionInterface
{
    public static function fromPrevious(ClientExceptionInterface $previous): self
    {
        return new self($previous->getMessage(), 0, $previous);
    }
}
