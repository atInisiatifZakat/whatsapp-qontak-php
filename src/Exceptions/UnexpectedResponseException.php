<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Exceptions;

use Throwable;
use Psr\Http\Message\ResponseInterface;

/**
 * The API answered 2xx but the body is not what this library expects.
 */
final class UnexpectedResponseException extends ClientSendingException
{
    public static function invalidBody(ResponseInterface $response, string $reason, ?Throwable $previous = null): self
    {
        return new self(
            \sprintf('Unexpected Qontak response (%s): %s', $reason, (string) $response->getBody()),
            $response->getStatusCode(),
            $previous,
            $response,
        );
    }
}
