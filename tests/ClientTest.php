<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests;

use Mockery;
use Http\Mock\Client as MockHttpClient;
use Psr\SimpleCache\CacheInterface;
use Nyholm\Psr7\Response as HttpResponse;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Http\Client\Exception\NetworkException;
use Inisiatif\WhatsappQontakPhp\Client;
use Psr\Http\Client\ClientExceptionInterface;
use Inisiatif\WhatsappQontakPhp\Credential;
use Inisiatif\WhatsappQontakPhp\ClientOptions;
use Inisiatif\WhatsappQontakPhp\Events\MessageSent;
use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Message\Receiver;
use Inisiatif\WhatsappQontakPhp\Events\MessageFailed;
use Inisiatif\WhatsappQontakPhp\Events\MessageSending;
use Inisiatif\WhatsappQontakPhp\RateLimit\RetryPolicy;
use Inisiatif\WhatsappQontakPhp\Events\MessageRateLimited;
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;
use Inisiatif\WhatsappQontakPhp\Exceptions\TransportException;
use Inisiatif\WhatsappQontakPhp\Events\CallableEventDispatcher;
use Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException;
use Inisiatif\WhatsappQontakPhp\Exceptions\UnexpectedResponseException;

final class ClientTest extends TestCase
{
    private const SUCCESS_BODY = '{"status": "success", "data": { "id": "dataId", "name": "Foo Bar"}}';

    private const TOKEN_BODY = '{"access_token":"access-token","token_type":"bearer","expires_in":31556952,"refresh_token":"refresh-token","created_at":1663138844}';

    private MockHttpClient $http;

    /**
     * @var object[]
     */
    private array $events = [];

    /**
     * @var int[]
     */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->http = new MockHttpClient();
        $this->events = [];
        $this->sleeps = [];
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function test_send_message_with_hmac(): void
    {
        $this->http->addResponse(new HttpResponse(201, [], self::SUCCESS_BODY));

        $response = $this->hmacClient()->send('templateId', 'channelId', $this->message());

        $this->assertSame('dataId', $response->getMessageId());
        $this->assertSame('Foo Bar', $response->getName());
        $this->assertSame([
            'id' => 'dataId',
            'name' => 'Foo Bar',
        ], $response->getData());

        $requests = $this->http->getRequests();
        $this->assertCount(1, $requests, 'HMAC needs no token request');

        $request = $requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.mekari.com/qontak/chat/v1/broadcasts/whatsapp/direct', (string) $request->getUri());
        $this->assertStringStartsWith('hmac username="clientId", algorithm="hmac-sha256"', $request->getHeaderLine('Authorization'));
        $this->assertNotSame('', $request->getHeaderLine('Date'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));

        $payload = $this->payload($request);
        $this->assertSame('templateId', $payload['message_template_id']);
        $this->assertSame('channelId', $payload['channel_integration_id']);
        $this->assertSame('+628000000000', $payload['to_number']);
        $this->assertSame('Foo bar', $payload['to_name']);
    }

    public function test_base_url_can_be_overridden(): void
    {
        $this->http->addResponse(new HttpResponse(201, [], self::SUCCESS_BODY));

        $client = new Client(Credential::hmac('clientId', 'secret'), $this->http, null, new ClientOptions(baseUrl: 'https://mock.test/qontak/'));
        $client->send('templateId', 'channelId', $this->message());

        $this->assertSame('https://mock.test/qontak/broadcasts/whatsapp/direct', (string) $this->http->getLastRequest()->getUri());
    }

    public function test_legacy_credential_keeps_oauth_flow(): void
    {
        $this->http->addResponse(new HttpResponse(200, [], self::TOKEN_BODY));
        $this->http->addResponse(new HttpResponse(200, [], self::SUCCESS_BODY));
        $this->http->addResponse(new HttpResponse(200, [], self::SUCCESS_BODY));

        $client = new Client(new Credential('username', 'password', 'clientId', 'secret'), $this->http);
        $client->send('templateId', 'channelId', $this->message());
        $client->send('templateId', 'channelId', $this->message());

        $requests = $this->http->getRequests();
        $this->assertCount(3, $requests, 'token is requested once and reused');
        $this->assertSame('https://service-chat.qontak.com/oauth/token', (string) $requests[0]->getUri());
        $this->assertSame('password', $this->payload($requests[0])['grant_type']);
        $this->assertSame('https://service-chat.qontak.com/api/open/v1/broadcasts/whatsapp/direct', (string) $requests[1]->getUri());
        $this->assertSame('Bearer access-token', $requests[1]->getHeaderLine('Authorization'));
    }

    public function test_legacy_token_is_refreshed_once_on_401(): void
    {
        $this->http->addResponse(new HttpResponse(200, [], self::TOKEN_BODY));
        $this->http->addResponse(new HttpResponse(401, [], '{"error":"invalid_token"}'));
        $this->http->addResponse(new HttpResponse(200, [], \str_replace('access-token', 'new-token', self::TOKEN_BODY)));
        $this->http->addResponse(new HttpResponse(200, [], self::SUCCESS_BODY));

        $client = new Client(new Credential('username', 'password', 'clientId', 'secret'), $this->http);
        $response = $client->send('templateId', 'channelId', $this->message());

        $this->assertSame('dataId', $response->getMessageId());
        $this->assertSame('Bearer new-token', $this->http->getLastRequest()->getHeaderLine('Authorization'));
    }

    public function test_legacy_token_is_shared_through_cache(): void
    {
        $store = [];
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->andReturnUsing(static function (string $key) use (&$store) {
            return $store[$key] ?? null;
        });
        $cache->shouldReceive('set')->andReturnUsing(static function (string $key, $value) use (&$store): bool {
            $store[$key] = $value;

            return true;
        });
        $credential = new Credential('username', 'password', 'clientId', 'secret');

        $this->http->addResponse(new HttpResponse(200, [], self::TOKEN_BODY));
        $this->http->addResponse(new HttpResponse(200, [], self::SUCCESS_BODY));
        $this->http->addResponse(new HttpResponse(200, [], self::SUCCESS_BODY));

        (new Client($credential, $this->http, null, new ClientOptions(cache: $cache)))->send('t', 'c', $this->message());
        (new Client($credential, $this->http, null, new ClientOptions(cache: $cache)))->send('t', 'c', $this->message());

        $this->assertCount(3, $this->http->getRequests(), 'second client reuses the cached token');
        $this->assertSame(['access-token'], \array_values($store));
    }

    public function test_throw_exception_when_sending_message(): void
    {
        $body = '{"status":"error","error":{"code":422,"messages":["Message Template has 4 variable, please adjust your payload."]}}';
        $this->http->addResponse(new HttpResponse(422, [], $body));

        try {
            $this->hmacClient()->send('templateId', 'channelId', $this->message());
            $this->fail('Exception expected');
        } catch (ClientSendingException $e) {
            $this->assertSame(422, $e->getCode());
            $this->assertSame($body, $e->getMessage());
            $this->assertNotNull($e->getResponse());
        }

        $this->assertEventTypes([MessageSending::class, MessageFailed::class]);
    }

    public function test_rate_limit_throws_without_retry_by_default(): void
    {
        $this->http->addResponse(new HttpResponse(429, [
            'Retry-After' => '5',
        ], '{"status":"error"}'));

        try {
            $this->hmacClient()->send('templateId', 'channelId', $this->message());
            $this->fail('Exception expected');
        } catch (RateLimitException $e) {
            $this->assertSame(429, $e->getCode());
            $this->assertSame(5, $e->getRetryAfter());
        }

        $this->assertSame([], $this->sleeps);
        $this->assertEventTypes([MessageSending::class, MessageRateLimited::class, MessageFailed::class]);

        /** @var MessageRateLimited $rateLimited */
        $rateLimited = $this->events[1];
        $this->assertFalse($rateLimited->willRetry());
    }

    public function test_rate_limit_is_retried_with_policy(): void
    {
        $this->http->addResponse(new HttpResponse(429, [
            'Retry-After' => '3',
        ], '{}'));
        $this->http->addResponse(new HttpResponse(201, [], self::SUCCESS_BODY));

        $response = $this->hmacClient(new RetryPolicy(maxRetries: 2))->send('templateId', 'channelId', $this->message());

        $this->assertSame('dataId', $response->getMessageId());
        $this->assertSame([3], $this->sleeps);
        $this->assertCount(2, $this->http->getRequests());
        $this->assertEventTypes([MessageSending::class, MessageRateLimited::class, MessageSending::class, MessageSent::class]);

        /** @var MessageSent $sent */
        $sent = $this->events[3];
        $this->assertSame(2, $sent->getAttempt());
        $this->assertSame($response, $sent->getResponse());
    }

    public function test_server_error_is_never_retried(): void
    {
        $this->http->addResponse(new HttpResponse(500, [], 'boom'));

        try {
            $this->hmacClient(new RetryPolicy(maxRetries: 3))->send('templateId', 'channelId', $this->message());
            $this->fail('Exception expected');
        } catch (ClientSendingException $e) {
            $this->assertSame(500, $e->getCode());
        }

        $this->assertCount(1, $this->http->getRequests());
    }

    public function test_network_error_is_wrapped_but_still_psr18(): void
    {
        $this->http->addException(new NetworkException('Connection refused', (new \Nyholm\Psr7\Factory\Psr17Factory())->createRequest('POST', '/')));

        try {
            $this->hmacClient()->send('templateId', 'channelId', $this->message());
            $this->fail('Exception expected');
        } catch (TransportException $e) {
            $this->assertInstanceOf(ClientSendingException::class, $e);
            $this->assertInstanceOf(ClientExceptionInterface::class, $e);
            $this->assertSame('Connection refused', $e->getMessage());
        }
    }

    public function test_invalid_success_body(): void
    {
        $this->http->addResponse(new HttpResponse(200, [], '<html>gateway</html>'));

        $this->expectException(UnexpectedResponseException::class);

        $this->hmacClient()->send('templateId', 'channelId', $this->message());
    }

    private function hmacClient(?RetryPolicy $retryPolicy = null): Client
    {
        return new Client(
            Credential::hmac('clientId', 'secret'),
            $this->http,
            null,
            new ClientOptions(
                eventDispatcher: new CallableEventDispatcher(function (object $event): void {
                    $this->events[] = $event;
                }),
                retryPolicy: $retryPolicy,
                sleeper: function (int $seconds): void {
                    $this->sleeps[] = $seconds;
                },
            ),
        );
    }

    private function message(): Message
    {
        return new Message(new Receiver('+628000000000', 'Foo bar'));
    }

    private function payload(RequestInterface $request): array
    {
        return (array) \json_decode((string) $request->getBody(), true);
    }

    /**
     * @param class-string[] $expected
     */
    private function assertEventTypes(array $expected): void
    {
        $this->assertSame($expected, \array_map(static fn (object $event): string => $event::class, $this->events));
    }
}
