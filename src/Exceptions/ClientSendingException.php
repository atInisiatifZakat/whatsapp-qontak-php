<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Exceptions;

use Exception;
use Throwable;
use Psr\Http\Message\ResponseInterface;

/**
 * Base exception of this library.
 *
 * For an HTTP error the code is the HTTP status code and the message is the raw response body.
 */
class ClientSendingException extends Exception
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        private ?ResponseInterface $response = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function make(ResponseInterface $response): self
    {
        return self::fromResponse($response);
    }

    public static function fromResponse(ResponseInterface $response): self
    {
        return new self((string) $response->getBody(), $response->getStatusCode(), null, $response);
    }

    public function getResponse(): ?ResponseInterface
    {
        return $this->response;
    }
}
