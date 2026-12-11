<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Http;

use JsonException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Client\ClientInterface as HttpClient;
use Inisiatif\WhatsappQontakPhp\Exceptions\TransportException;
use Inisiatif\WhatsappQontakPhp\Exceptions\UnexpectedResponseException;

/**
 * Thin PSR-18 wrapper: builds JSON requests, maps transport errors and decodes JSON bodies.
 *
 * @internal
 */
final class HttpTransport
{
    public function __construct(
        private HttpClient $httpClient,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
    }

    public function createJsonRequest(string $method, string $url, string $json): RequestInterface
    {
        return $this->requestFactory->createRequest($method, $url)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody($this->streamFactory->createStream($json));
    }

    /**
     * @throws TransportException
     */
    public function send(RequestInterface $request): ResponseInterface
    {
        try {
            return $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw TransportException::fromPrevious($e);
        }
    }

    /**
     * @throws UnexpectedResponseException
     */
    public static function decodeJson(ResponseInterface $response): array
    {
        try {
            $decoded = \json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw UnexpectedResponseException::invalidBody($response, 'invalid JSON', $e);
        }

        if (! \is_array($decoded)) {
            throw UnexpectedResponseException::invalidBody($response, 'JSON object expected');
        }

        return $decoded;
    }

    public static function encodeJson(array $data): string
    {
        return \json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
