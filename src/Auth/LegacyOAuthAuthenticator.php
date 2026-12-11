<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Auth;

use Psr\SimpleCache\CacheInterface;
use Psr\Http\Message\RequestInterface;
use Inisiatif\WhatsappQontakPhp\Credential;
use Inisiatif\WhatsappQontakPhp\Http\HttpTransport;
use Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException;
use Inisiatif\WhatsappQontakPhp\Exceptions\UnexpectedResponseException;

/**
 * Legacy Qontak OAuth password grant on service-chat.qontak.com.
 *
 * @deprecated Qontak replaced this host by the Mekari API Gateway, use HmacAuthenticator.
 */
final class LegacyOAuthAuthenticator implements RefreshableAuthenticator
{
    public const TOKEN_URL = 'https://service-chat.qontak.com/oauth/token';

    /**
     * Token is refreshed this many seconds before it expires.
     */
    private const EXPIRY_MARGIN = 60;

    private ?string $accessToken = null;

    public function __construct(
        private Credential $credential,
        private HttpTransport $transport,
        private ?CacheInterface $cache = null,
        private string $tokenUrl = self::TOKEN_URL,
    ) {
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        return $request->withHeader('Authorization', 'Bearer ' . $this->accessToken());
    }

    public function invalidate(): void
    {
        $this->accessToken = null;
        $this->cache?->delete($this->cacheKey());
    }

    private function accessToken(): string
    {
        if ($this->accessToken !== null) {
            return $this->accessToken;
        }

        /** @var mixed $cached */
        $cached = $this->cache?->get($this->cacheKey());

        if (\is_string($cached) && $cached !== '') {
            return $this->accessToken = $cached;
        }

        [$token, $ttl] = $this->requestToken();
        $this->cache?->set($this->cacheKey(), $token, $ttl);

        return $this->accessToken = $token;
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    private function requestToken(): array
    {
        $request = $this->transport->createJsonRequest(
            'POST',
            $this->tokenUrl,
            HttpTransport::encodeJson($this->credential->getOAuthCredential()),
        );

        $response = $this->transport->send($request);

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw ClientSendingException::fromResponse($response);
        }

        $body = HttpTransport::decodeJson($response);

        if (! isset($body['access_token']) || ! \is_string($body['access_token']) || $body['access_token'] === '') {
            throw UnexpectedResponseException::invalidBody($response, 'missing access_token');
        }

        $ttl = isset($body['expires_in']) && \is_numeric($body['expires_in'])
            ? \max(1, (int) $body['expires_in'] - self::EXPIRY_MARGIN)
            : null;

        return [$body['access_token'], $ttl];
    }

    private function cacheKey(): string
    {
        // PSR-16 forbids {}()/\@: in keys, a hash keeps it portable.
        return 'qontak_oauth_' . \sha1($this->credential->getClientId() . '|' . $this->credential->getUsername());
    }
}
