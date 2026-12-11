<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp;

use Closure;
use Psr\SimpleCache\CacheInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Inisiatif\WhatsappQontakPhp\RateLimit\RetryPolicy;
use Inisiatif\WhatsappQontakPhp\Auth\Authenticator;

/**
 * Optional Client settings, meant to be used with named arguments:
 *
 *     new ClientOptions(eventDispatcher: $dispatcher, retryPolicy: new RetryPolicy(maxRetries: 2));
 */
final class ClientOptions
{
    public const HMAC_BASE_URL = 'https://api.mekari.com/qontak/chat/v1';

    public const LEGACY_BASE_URL = 'https://service-chat.qontak.com/api/open/v1';

    /**
     * @param string|null $baseUrl API base URL including version prefix, defaults per auth mode
     * @param CacheInterface|null $cache stores the legacy OAuth token across processes (unused by HMAC)
     * @param Authenticator|null $authenticator overrides the authenticator derived from the Credential
     * @param (Closure(int): void)|null $sleeper waits between retries, defaults to sleep()
     */
    public function __construct(
        private ?string $baseUrl = null,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ?RetryPolicy $retryPolicy = null,
        private ?CacheInterface $cache = null,
        private ?RequestFactoryInterface $requestFactory = null,
        private ?StreamFactoryInterface $streamFactory = null,
        private ?Authenticator $authenticator = null,
        private ?Closure $sleeper = null,
    ) {
    }

    /**
     * Keys: base_url, max_retries, max_retry_delay. Unknown keys are ignored.
     */
    public static function fromArray(array $config): self
    {
        return new self(
            baseUrl: self::nonEmptyString($config, 'base_url'),
            retryPolicy: new RetryPolicy(
                maxRetries: (int) ($config['max_retries'] ?? 0),
                maxDelaySeconds: (int) ($config['max_retry_delay'] ?? 10),
            ),
        );
    }

    public function getBaseUrl(): ?string
    {
        return $this->baseUrl;
    }

    public function getEventDispatcher(): ?EventDispatcherInterface
    {
        return $this->eventDispatcher;
    }

    public function getRetryPolicy(): RetryPolicy
    {
        return $this->retryPolicy ?? RetryPolicy::none();
    }

    public function getCache(): ?CacheInterface
    {
        return $this->cache;
    }

    public function getRequestFactory(): ?RequestFactoryInterface
    {
        return $this->requestFactory;
    }

    public function getStreamFactory(): ?StreamFactoryInterface
    {
        return $this->streamFactory;
    }

    public function getAuthenticator(): ?Authenticator
    {
        return $this->authenticator;
    }

    /**
     * @return Closure(int): void
     */
    public function getSleeper(): Closure
    {
        return $this->sleeper ?? static function (int $seconds): void {
            \sleep(\max(0, $seconds));
        };
    }

    private static function nonEmptyString(array $config, string $key): ?string
    {
        if (! isset($config[$key]) || ! \is_string($config[$key]) || $config[$key] === '') {
            return null;
        }

        return $config[$key];
    }
}
