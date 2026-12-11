# WhatsApp Qontak API

Sending WhatsApp message via Qontak API, using [HTTPlug](https://github.com/php-http/httplug).

## Installation

First install HTTPlug [adapter or client](https://docs.php-http.org/en/latest/clients.html)
and PSR-17 package compatible

```bash
composer require php-http/curl-client laminas/laminas-diactoros
```

and then install this package :

```bash
composer require inisiatif/whatsapp-qontak-php
```

## Usage

### Non framework usage

First your must be created a valid and approved WhatsApp template.

Requests are sent to the Mekari API Gateway (`https://api.mekari.com`) and signed with
[Mekari HMAC authentication](https://qontak.stoplight.io/docs/omnichannel-hub/3f11066e2ce6c-api-mekari-v1-0).
Create an application at [developers.mekari.com](https://developers.mekari.com/) to get the client ID and client secret.

```php
use Inisiatif\WhatsappQontakPhp\Client;
use Inisiatif\WhatsappQontakPhp\Credential;
use Inisiatif\WhatsappQontakPhp\Message\Body;
use Inisiatif\WhatsappQontakPhp\Message\Button;
use Inisiatif\WhatsappQontakPhp\Message\Header;
use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Message\Receiver;
use Inisiatif\WhatsappQontakPhp\Message\Language;

$credentials = Credential::hmac('mekariClientId', 'mekariClientSecret');

$client = new Client($credentials);

// Create message receiver
$receiver = new Receiver('+6281318788271', 'Nuradiyana');

// [Optional] Create language, supported 'en' and 'id', default is 'id'
$language = new Language('id');

// [Optional] Create params message body
$body = [
    new Body('Nuradiyana'),
    new Body('Gorengan'),
];

// [Optional] Create header message, support "DOCUMENT", "VIDEO", "IMAGE"
$header = new Header(
    Header::TYPE_DOCUMENT, 'https://example.com/link-to-file-url.pdf', 'file-name.pdf'
);

// [Optional] Create buttons
$buttons = [new Button('url', 'https://example.com')];

$message = new Message($receiver, $language, $body, $header, $buttons);
$response = $client->send('templateId', 'channelId', $message);

// Message Id and Receiver Name
echo $response->getMessageId();
echo $response->getName();

// All raw data
\var_dump($response->getData());
```

### Using in Laravel as Notification Channel

1. Add new config value in `config/services.php` and then setting each value in `.env`

```php
'qontak' => [
    // Mekari API credentials (developers.mekari.com)
    'client_id' => env('QONTAK_CLIENT_ID'),
    'client_secret' => env('QONTAK_CLIENT_SECRET'),
    // Optional
    // 'base_url' => env('QONTAK_BASE_URL'),        // default https://api.mekari.com/qontak/chat/v1
    // 'max_retries' => 0,                          // in-process retries on HTTP 429
    // 'max_retry_delay' => 10,                     // give up retrying when the API asks to wait longer (seconds)
],
```

2. Add this code in `register` method `AppServiceProvider`

```php
$this->app->singleton(\Inisiatif\WhatsappQontakPhp\ClientInterface::class, function () {
    return $this->app->runningUnitTests() ? \Inisiatif\WhatsappQontakPhp\ClientFactory::makeTestingClient() :  \Inisiatif\WhatsappQontakPhp\ClientFactory::makeFromArray(
        config('services.qontak')
    );
});
```

3. Then create or register `ContakChannel` in notification class

```php
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Inisiatif\WhatsappQontakPhp\Message\Message;
use Inisiatif\WhatsappQontakPhp\Message\Receiver;
use Inisiatif\WhatsappQontakPhp\Illuminate\Envelope;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakChannel;
use Inisiatif\WhatsappQontakPhp\Illuminate\QontakNotification;

class InvoicePaid extends Notification implements QontakNotification
{
    use Queueable;
 
    public function via($notifiable): array
    {
        return [QontakChannel::class];
    }
 
    public function toQontak($notifiable): Envelope
    {
        // First create message object
        $receiver = new Receiver('+6281318788271', 'Nuradiyana');
        $message = new Message($receiver);
        
        // Then create envelope object and return it
        return new Envelope('templateId', 'channelId', $message);
    }
}
```

### Events

Pass any [PSR-14](https://www.php-fig.org/psr/psr-14/) dispatcher in `ClientOptions`. Dispatched events, all in
`Inisiatif\WhatsappQontakPhp\Events`:

| Event | When |
| --- | --- |
| `MessageSending` | before every HTTP attempt |
| `MessageSent` | message accepted, carries the `Response` and the duration |
| `MessageRateLimited` | on every HTTP 429, tells whether the client retries |
| `MessageFailed` | right before `send()` throws |

```php
use Inisiatif\WhatsappQontakPhp\ClientOptions;
use Inisiatif\WhatsappQontakPhp\Events\CallableEventDispatcher;

// Laravel's dispatcher is not PSR-14, bridge it with a closure
$options = new ClientOptions(
    eventDispatcher: new CallableEventDispatcher(fn (object $event) => event($event)),
);

$client = new Client($credentials, null, $logger, $options);
```

### Rate limit

An HTTP 429 throws `RateLimitException` (a `ClientSendingException` with code `429`).
`getRetryAfter()` returns the seconds to wait, read from `Retry-After`, `RateLimit-*` / `X-RateLimit-*` headers
or the legacy `rate_limit_reset` body.

- **Queued notifications**: `QontakChannel` releases the job back to the queue for that delay (+2 seconds).
- **In-process retry** (off by default): `new ClientOptions(retryPolicy: new RetryPolicy(maxRetries: 2, maxDelaySeconds: 10))`.
  Only 429 is retried. Server errors (5xx) are never retried, because the broadcast endpoint is not idempotent.

### Migrating from the legacy Qontak API

`service-chat.qontak.com` is deprecated by Qontak. Existing code keeps working without changes:
a `Credential` with a username and password still uses the old OAuth password grant, and triggers an
`E_USER_DEPRECATED` notice. To migrate:

1. Create a Mekari API application and get its client ID and client secret (these are different from the old Qontak ones).
2. Replace `new Credential($username, $password, $clientId, $clientSecret)` with `Credential::hmac($clientId, $clientSecret)`,
   or remove `username` / `password` from the config array.

Until then, pass a [PSR-16](https://www.php-fig.org/psr/psr-16/) cache in `ClientOptions(cache: ...)` to share the
legacy access token between workers.

## Testing

🧹 Fixing codebase with **Easy Coding Standard**:

```bash
composer ecs
```

⚗️ Run static analysis using **Psalm**:

```bash
composer psalm
```

🚀 Run the entire test suite:

```bash
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
