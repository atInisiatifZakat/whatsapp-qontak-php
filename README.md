# WhatsApp Qontak API

Send WhatsApp template messages through the [Qontak Omnichannel API](https://docs.qontak.com/docs/omnichannel-hub),
using any [PSR-18](https://www.php-fig.org/psr/psr-18/) HTTP client.

Requests go to the Mekari API Gateway (`https://api.mekari.com`) and are signed with
[Mekari HMAC authentication](https://qontak.stoplight.io/docs/omnichannel-hub/3f11066e2ce6c-api-mekari-v1-0).
The old `service-chat.qontak.com` host is deprecated by Qontak, see [Migrating from the legacy API](#migrating-from-the-legacy-api).

## Requirements

- PHP 8.0 or newer
- A PSR-18 HTTP client and PSR-17 factories, discovered automatically

## Installation

Install an HTTP client and a PSR-17 implementation, for example:

```bash
composer require php-http/curl-client nyholm/psr7
```

Then install this package:

```bash
composer require inisiatif/whatsapp-qontak-php
```

## Getting credentials

1. Log in to [developers.mekari.com](https://developers.mekari.com/) with your Mekari SSO account.
2. Open **Applications** and create an application **under the same company as your Qontak account**,
   with the Qontak Chat scopes you need.
3. Copy the **client ID** and **client secret**.

> If the application belongs to another company, the gateway accepts the signature but Qontak answers
> `401 {"status":"error","error":{"code":401,"messages":["Invalid credentials"]}}`.

You also need:

| Value | Where to find it |
| --- | --- |
| Template ID | `GET /qontak/chat/v1/templates/whatsapp`. The template must be `APPROVED`. |
| Channel integration ID | `GET /qontak/chat/v1/integrations?target_channel=wa`, or the `channel_integration_id` of the template detail (`GET /qontak/chat/v1/templates/{id}/whatsapp`) |

Keep the client secret out of version control, for example in a git ignored `.env` file.

## Usage

### Non framework usage

```php
use Inisiatif\WhatsappQontakPhp\Client;
use Inisiatif\WhatsappQontakPhp\Credential;
use Inisiatif\WhatsappQontakPhp\Message\Body;
use Inisiatif\WhatsappQontakPhp\Message\Button;
use Inisiatif\WhatsappQontakPhp\Message\Header;
use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Message\Receiver;
use Inisiatif\WhatsappQontakPhp\Message\Language;

$client = new Client(Credential::hmac('client-id', 'client-secret'));

// Receiver: phone number with country code, without "+"
$receiver = new Receiver('6281234567890', 'John Doe');

// [Optional] Language, 'id' (default) or 'en'
$language = new Language('id');

// [Optional] Values of the template body variables {{1}}, {{2}}, ... in order
$body = [
    new Body('John Doe'),
    new Body('INV-001'),
];

// [Optional] Header media: Header::TYPE_IMAGE, Header::TYPE_VIDEO or Header::TYPE_DOCUMENT
$header = new Header(Header::TYPE_IMAGE, 'https://example.com/banner.jpg', 'banner.jpg');

// [Optional] Dynamic button values, in template order
$buttons = [new Button('url', 'https://example.com')];

$message = new Message($receiver, $language, $body, $header, $buttons);
$response = $client->send('template-id', 'channel-integration-id', $message);

$response->getMessageId(); // broadcast id
$response->getName();      // receiver name
$response->getData();      // raw "data" of the API response
```

The body and button arrays must match the template exactly, otherwise Qontak answers `422`
(e.g. `Message Template has 4 variable, please adjust your payload.`).

### Options

The fourth constructor argument takes a `ClientOptions`, meant to be used with named arguments:

```php
use Inisiatif\WhatsappQontakPhp\ClientOptions;
use Inisiatif\WhatsappQontakPhp\RateLimit\RetryPolicy;

$client = new Client($credential, $httpClient, $logger, new ClientOptions(
    baseUrl: 'https://api.mekari.com/qontak/chat/v1',     // default
    eventDispatcher: $psr14Dispatcher,                    // see Events
    retryPolicy: new RetryPolicy(maxRetries: 2),          // see Rate limit
));
```

### Handling errors

Every exception extends `Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException`.
For HTTP errors, the code is the HTTP status and the message is the raw response body.

| Exception | When |
| --- | --- |
| `RateLimitException` | HTTP 429, see [Rate limit](#rate-limit) |
| `TransportException` | network failure (DNS, timeout, ...), also a PSR-18 `ClientExceptionInterface` |
| `UnexpectedResponseException` | HTTP 2xx with a body that is not the expected JSON |
| `ClientSendingException` | any other HTTP error, e.g. `401` (credentials) or `422` (payload) |

```php
use Inisiatif\WhatsappQontakPhp\Exceptions\RateLimitException;
use Inisiatif\WhatsappQontakPhp\Exceptions\ClientSendingException;

try {
    $client->send('template-id', 'channel-integration-id', $message);
} catch (RateLimitException $e) {
    $seconds = $e->getRetryAfter(); // null when the API did not tell
} catch (ClientSendingException $e) {
    $status = $e->getCode();
    $body = $e->getMessage();
    $httpResponse = $e->getResponse(); // PSR-7 response, null for network errors
}
```

### Rate limit

An HTTP 429 throws `RateLimitException` (code `429`). `getRetryAfter()` reads the `Retry-After` header,
then `RateLimit-*` / `X-RateLimit-*` headers, then the legacy `rate_limit_reset` value in the body.

- **Queued notifications and jobs**: use the `ReleaseOnRateLimit` job middleware, it releases the job back to the
  queue for that delay plus 2 seconds (30 + 2 when the API gives no delay). The `QueuedQontakNotification` trait
  wires it for a queued notification, see [Using in Laravel](#using-in-laravel-as-notification-channel).
  For a job that sends through the client or a non queued notification, add it yourself:
  ```php
  use Inisiatif\WhatsappQontakPhp\Illuminate\ReleaseOnRateLimit;

  public function middleware(): array
  {
      return [new ReleaseOnRateLimit(fallbackSeconds: 30)];
  }
  ```
  `QontakChannel` cannot release a queued notification by itself: Laravel hands the queue job to
  `SendQueuedNotifications`, not to the notification, so without the middleware a 429 fails the job.
- **In process retry** is off by default. Enable it with `RetryPolicy`:
  ```php
  new ClientOptions(retryPolicy: new RetryPolicy(maxRetries: 2, maxDelaySeconds: 10));
  ```
  The client sleeps for the announced delay (or 1, 2, 4... seconds when unknown) and gives up when the API asks to
  wait longer than `maxDelaySeconds`. Only 429 is retried: server errors (5xx) never are, because the broadcast
  endpoint is not idempotent and a retry could send the message twice.

### Staying under the rate limit

Qontak limits requests per organization, e.g. `rate_limit_limit: 100` in the 429 body. Register a `Throttle` so
queued sends never reach it, and `ReleaseOnRateLimit` releases a job instead of calling Qontak when the budget of
the current window is used up:

```php
use Inisiatif\WhatsappQontakPhp\RateLimit\Throttle;
use Inisiatif\WhatsappQontakPhp\Illuminate\ReleaseOnRateLimit;
use Inisiatif\WhatsappQontakPhp\Illuminate\LaravelCounterStore;

// AppServiceProvider::boot()
ReleaseOnRateLimit::useThrottle(fn () => Throttle::fromArray(
    new LaravelCounterStore($this->app->make('cache')->store('redis')),
    [
        'rate_limit' => 40,         // sends per window for this application
        'rate_limit_window' => 1,   // seconds
        'bulk_share' => 0.5,        // part of the budget bulk notifications may use
        'prefix' => 'qontak-throttle',
    ],
));
```

- The counters live in the cache store you pass. Use one with atomic increments shared by all workers (redis,
  database, memcached).
- **Several applications on one Qontak account**: each one needs its own share, and the shares together must stay
  under the account limit (e.g. 40 + 30 + 10 for a limit of 100, keeping a margin). Applications with a common cache
  store may share one budget by using the same store and prefix.
- Notifications implementing `QontakBulkNotification` only use `bulk_share` of the budget, so transactional
  messages are not stuck behind a mass send.
- After a 429 that still gets through, every worker of the application pauses until Qontak resets.
- Released jobs are spread over a few seconds, so they do not all wake up in the same window.
- Only queued sends that run through the middleware are throttled. A notification sent with `notifyNow()` outside a
  job is not.

### Events

Pass any [PSR-14](https://www.php-fig.org/psr/psr-14/) dispatcher in `ClientOptions`. All events live in
`Inisiatif\WhatsappQontakPhp\Events` and expose the template ID, channel ID, message and attempt number.

| Event | When | Extra data |
| --- | --- | --- |
| `MessageSending` | before every HTTP attempt | |
| `MessageSent` | message accepted | `getResponse()`, `getDurationMs()` |
| `MessageRateLimited` | every HTTP 429 | `getRateLimit()`, `willRetry()`, `getRetryInSeconds()` |
| `MessageFailed` | right before `send()` throws | `getException()`, `getDurationMs()` |

Laravel's dispatcher is not PSR-14, bridge it with `CallableEventDispatcher`:

```php
use Inisiatif\WhatsappQontakPhp\Events\CallableEventDispatcher;

new ClientOptions(eventDispatcher: new CallableEventDispatcher(fn (object $event) => event($event)));
```

### Using in Laravel as Notification Channel

1. Add the config in `config/services.php`, then set the values in `.env`:

```php
'qontak' => [
    // Mekari API credentials (developers.mekari.com)
    'client_id' => env('QONTAK_CLIENT_ID'),
    'client_secret' => env('QONTAK_CLIENT_SECRET'),

    // Optional
    'base_url' => env('QONTAK_BASE_URL'),       // default https://api.mekari.com/qontak/chat/v1
    'max_retries' => 0,                         // in process retries on HTTP 429
    'max_retry_delay' => 10,                    // give up when the API asks to wait longer (seconds)
],
```

2. Register the client in the `register` method of `AppServiceProvider`:

```php
use Inisiatif\WhatsappQontakPhp\ClientFactory;
use Inisiatif\WhatsappQontakPhp\ClientInterface;

$this->app->singleton(ClientInterface::class, function ($app) {
    return $app->runningUnitTests()
        ? ClientFactory::makeTestingClient()
        : ClientFactory::makeFromArray(config('services.qontak'), null, $app->make('log'));
});
```

To also dispatch [events](#events), build the client yourself. Note that a `ClientOptions` you pass replaces the
`base_url`, `max_retries` and `max_retry_delay` config keys:

```php
use Inisiatif\WhatsappQontakPhp\Client;
use Inisiatif\WhatsappQontakPhp\Credential;
use Inisiatif\WhatsappQontakPhp\ClientOptions;
use Inisiatif\WhatsappQontakPhp\RateLimit\RetryPolicy;
use Inisiatif\WhatsappQontakPhp\Events\CallableEventDispatcher;

$this->app->singleton(ClientInterface::class, function ($app) {
    $config = config('services.qontak');

    return new Client(Credential::fromArray($config), null, $app->make('log'), new ClientOptions(
        baseUrl: $config['base_url'] ?? null,
        eventDispatcher: new CallableEventDispatcher(fn (object $event) => event($event)),
        retryPolicy: new RetryPolicy(maxRetries: (int) ($config['max_retries'] ?? 0)),
    ));
});
```

3. Use `QontakChannel` in a notification:

```php
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Message\Receiver;
use Inisiatif\WhatsappQontakPhp\Illuminate\Envelope;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakChannel;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakShouldDelay;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakNotification;
use Inisiatif\WhatsappQontakPhp\Illuminate\QueuedQontakNotification;

class InvoicePaid extends Notification implements ShouldQueue, QontakNotification, QontakShouldDelay
{
    use Queueable;
    use QueuedQontakNotification;

    public function via($notifiable): array
    {
        return [QontakChannel::class];
    }

    public function toQontak($notifiable): Envelope
    {
        $message = new Message(new Receiver('6281234567890', 'John Doe'));

        return new Envelope('template-id', 'channel-integration-id', $message);
    }

    // [Optional] seconds to release the job for on HTTP 429 when the API gives no delay
    public function getReleaseDelay(): int
    {
        return 30;
    }
}
```

`QueuedQontakNotification` adds:

- `middleware()`: `ReleaseOnRateLimit`, so a 429 releases the job instead of failing it.
- `$maxExceptions = 1`: any other error fails the job at once. The broadcast endpoint is not idempotent, a retry
  after a timeout or 5xx could send the message twice.
- `retryUntil()`: 429s are waited out for up to one hour. Override the method to change it.

Remove `$tries` from the notification: a released job counts as an attempt, so `$tries = 1` fails it on the retry.

`QontakChannel::send()` returns the Qontak `Response`, so Laravel's `NotificationSent` event carries it. Listen to
it to store the message id, e.g. to match Qontak delivery webhooks later:

```php
Event::listen(function (NotificationSent $event) {
    if ($event->channel === QontakChannel::class && $event->response !== null) {
        $event->response->getMessageId();
    }
});
```

[Optional] Implement `HasQontakSubject` to tell a message log which record the notification is about, e.g. the
donation behind a notification sent to a donor. The package itself does not read it.

```php
use Inisiatif\WhatsappQontakPhp\Illuminate\HasQontakSubject;

public function getQontakSubject(): ?object
{
    return $this->invoice;
}
```

### Testing your application

`ClientFactory::makeTestingClient()` returns a `NullClient` that sends nothing and returns a fake `Response`.

## Migrating from the legacy API

Qontak deprecated `service-chat.qontak.com`, `chat-service.qontak.com` and `app.qontak.com` in favour of
`api.mekari.com`, which only accepts HMAC. The access token and refresh token shown in Qontak settings
belong to the legacy host and do not work on `api.mekari.com`.

Existing code keeps working: a `Credential` built with a username and password still uses the legacy OAuth
password grant on the old host, and triggers an `E_USER_DEPRECATED` notice. To migrate:

1. [Get Mekari API credentials](#getting-credentials). They are different from the old Qontak client ID and secret.
2. Replace `new Credential($username, $password, $clientId, $clientSecret)` with
   `Credential::hmac($clientId, $clientSecret)`, or remove `username` and `password` from the config array
   (you can also force it with `'auth' => 'hmac'`).

Until you migrate, pass a [PSR-16](https://www.php-fig.org/psr/psr-16/) cache in `ClientOptions(cache: ...)`
to share the legacy access token between workers instead of requesting one per process.

## Development

🧹 Fix the code style with **Easy Coding Standard**:

```bash
composer ecs
```

⚗️ Run static analysis with **Psalm** (Psalm 4 runs on PHP 8.3 or older):

```bash
composer psalm
```

🚀 Run the test suite:

```bash
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
