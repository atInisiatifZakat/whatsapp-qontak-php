<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp;

use Closure;
use Psr\Log\NullLogger;
use Psr\Log\LoggerInterface;
use Psr\Http\Message\ResponseInterface;
use Http\Discovery\Psr18ClientDiscovery;
use Http\Discovery\Psr17FactoryDiscovery;
use Inisiatif\WhatsappQontakPhp\Events\MessageSent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Auth\Authenticator;
use Inisiatif\WhatsappQontakPhp\Http\HttpTransport;
use Inisiatif\WhatsappQontakPhp\Events\MessageFailed;
use Inisiatif\WhatsappQontakPhp\Events\MessageEvent;
use Inisiatif\WhatsappQontakPhp\RateLimit\RetryPolicy;
use Inisiatif\WhatsappQontakPhp\Events\MessageSending;
use Inisiatif\WhatsappQontakPhp\Auth\HmacAuthenticator;
use Psr\Http\Client\ClientInterface as HttpClient;
use Inisiatif\WhatsappQontakPhp\Events\MessageRateLimited;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;
use Inisiatif\WhatsappQontakPhp\Auth\LegacyOAuthAuthenticator;
use Inisiatif\WhatsappQontakPhp\Auth\RefreshableAuthenticator;
use Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException;
use Inisiatif\WhatsappQontakPhp\Exceptions\UnexpectedResponseException;

final class Client implements ClientInterface
{
    private const DIRECT_BROADCAST_PATH = '/broadcasts/whatsapp/direct';

    private HttpTransport $transport;

    private Authenticator $authenticator;

    private LoggerInterface $logger;

    private ?EventDispatcherInterface $events;

    private RetryPolicy $retryPolicy;

    /**
     * @var Closure(int): void
     */
    private Closure $sleeper;

    private string $baseUrl;

    public function __construct(
        Credential $credential,
        ?HttpClient $httpClient = null,
        ?LoggerInterface $logger = null,
        ?ClientOptions $options = null,
    ) {
        $options ??= new ClientOptions();

        $this->transport = new HttpTransport(
            $httpClient ?? Psr18ClientDiscovery::find(),
            $options->getRequestFactory() ?? Psr17FactoryDiscovery::findRequestFactory(),
            $options->getStreamFactory() ?? Psr17FactoryDiscovery::findStreamFactory(),
        );

        $this->logger = $logger ?? new NullLogger();
        $this->events = $options->getEventDispatcher();
        $this->retryPolicy = $options->getRetryPolicy();
        $this->sleeper = $options->getSleeper();

        $this->authenticator = $options->getAuthenticator() ?? $this->makeAuthenticator($credential, $options);
        $this->baseUrl = \rtrim(
            $options->getBaseUrl() ?? ($credential->usesHmac() ? ClientOptions::HMAC_BASE_URL : ClientOptions::LEGACY_BASE_URL),
            '/'
        );
    }

    public function send(string $templateId, string $channelId, Message $message): Response
    {
        $payload = HttpTransport::encodeJson([
            'message_template_id' => $templateId,
            'channel_integration_id' => $channelId,
        ] + MessageUtil::makeRequestBody($message));

        $startedAt = \microtime(true);
        $attempt = 0;

        while (true) {
            $attempt++;
            $this->dispatch(new MessageSending($templateId, $channelId, $message, $attempt));

            try {
                $response = $this->postDirectBroadcast($payload);
                $this->dispatch(new MessageSent($templateId, $channelId, $message, $attempt, $response, self::elapsedMs($startedAt)));

                return $response;
            } catch (RateLimitException $e) {
                $delay = $this->retryPolicy->delayFor($attempt, $e->getRetryAfter());

                $this->logger->warning('[WhatsappQontakPhp] Rate limited', [
                    'attempt' => $attempt,
                    'retry_after' => $e->getRetryAfter(),
                    'retry_in' => $delay,
                ]);
                $this->dispatch(new MessageRateLimited($templateId, $channelId, $message, $attempt, $e, $delay));

                if ($delay === null) {
                    throw $this->failed($templateId, $channelId, $message, $attempt, $e, $startedAt);
                }

                ($this->sleeper)($delay);

                continue;
            } catch (ClientSendingException $e) {
                throw $this->failed($templateId, $channelId, $message, $attempt, $e, $startedAt);
            }
        }
    }

    /**
     * @throws ClientSendingException
     */
    private function postDirectBroadcast(string $payload): Response
    {
        $request = $this->transport->createJsonRequest('POST', $this->baseUrl . self::DIRECT_BROADCAST_PATH, $payload);

        $response = $this->transport->send($this->authenticator->authenticate($request));

        // A legacy OAuth token may have been revoked or expired: fetch a new one and try once more.
        if ($response->getStatusCode() === 401 && $this->authenticator instanceof RefreshableAuthenticator) {
            $this->authenticator->invalidate();
            $response = $this->transport->send($this->authenticator->authenticate($request));
        }

        return $this->parseResponse($response);
    }

    /**
     * @throws ClientSendingException
     */
    private function parseResponse(ResponseInterface $response): Response
    {
        $status = $response->getStatusCode();

        if ($status === 429) {
            throw RateLimitException::fromResponse($response);
        }

        if ($status < 200 || $status >= 300) {
            throw ClientSendingException::fromResponse($response);
        }

        $body = HttpTransport::decodeJson($response);
        $data = $body['data'] ?? null;

        if (! \is_array($data) || ! isset($data['id'], $data['name'])) {
            throw UnexpectedResponseException::invalidBody($response, 'missing data.id or data.name');
        }

        $this->logger->info(\sprintf('[WhatsappQontakPhp] Response %s', $status), $body);

        /** @var array<string, mixed> $data */
        return new Response((string) $data['id'], (string) $data['name'], $data);
    }

    private function failed(
        string $templateId,
        string $channelId,
        Message $message,
        int $attempt,
        ClientSendingException $e,
        float $startedAt,
    ): ClientSendingException {
        $this->logger->error('[WhatsappQontakPhp] Sending failed', [
            'status' => $e->getCode(),
            'attempt' => $attempt,
            'reason' => $e->getMessage(),
        ]);

        $this->dispatch(new MessageFailed($templateId, $channelId, $message, $attempt, $e, self::elapsedMs($startedAt)));

        return $e;
    }

    private function makeAuthenticator(Credential $credential, ClientOptions $options): Authenticator
    {
        if ($credential->usesHmac()) {
            return new HmacAuthenticator($credential->getClientId(), $credential->getClientSecret());
        }

        @\trigger_error(
            'Qontak OAuth password grant (service-chat.qontak.com) is deprecated, use Credential::hmac() with Mekari API credentials.',
            \E_USER_DEPRECATED
        );

        /** @psalm-suppress DeprecatedClass */
        return new LegacyOAuthAuthenticator($credential, $this->transport, $options->getCache());
    }

    private function dispatch(MessageEvent $event): void
    {
        $this->events?->dispatch($event);
    }

    private static function elapsedMs(float $startedAt): float
    {
        return (\microtime(true) - $startedAt) * 1000;
    }
}
