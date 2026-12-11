<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp;

use Psr\Log\LoggerInterface;
use Psr\Http\Client\ClientInterface as HttpClient;

final class ClientFactory
{
    /**
     * @var array<string, Client>
     */
    private static array $clients = [];

    private static ?NullClient $nullClient = null;

    /**
     * Config keys: client_id, client_secret, and optionally auth, username, password (legacy OAuth),
     * base_url, max_retries, max_retry_delay.
     *
     * The same config and dependencies return the same instance.
     */
    public static function makeFromArray(
        array $config,
        ?HttpClient $httpClient = null,
        ?LoggerInterface $logger = null,
        ?ClientOptions $options = null,
    ): ClientInterface {
        $key = \sha1(\serialize([
            $config,
            $httpClient ? \spl_object_id($httpClient) : null,
            $logger ? \spl_object_id($logger) : null,
            $options ? \spl_object_id($options) : null,
        ]));

        return self::$clients[$key] ??= new Client(
            Credential::fromArray($config),
            $httpClient,
            $logger,
            $options ?? ClientOptions::fromArray($config),
        );
    }

    public static function makeTestingClient(): ClientInterface
    {
        return self::$nullClient ??= new NullClient();
    }

    /**
     * Forget memoized clients (useful in tests or long running workers after a config change).
     */
    public static function flush(): void
    {
        self::$clients = [];
        self::$nullClient = null;
    }
}
