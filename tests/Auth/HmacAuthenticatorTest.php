<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests\Auth;

use PHPUnit\Framework\TestCase;
use Nyholm\Psr7\Factory\Psr17Factory;
use Inisiatif\WhatsappQontakPhp\Auth\HmacAuthenticator;

final class HmacAuthenticatorTest extends TestCase
{
    /**
     * Fri, 02 Oct 2026 08:00:00 GMT
     */
    private const NOW = 1790928000;

    public function test_signs_request_with_known_vector(): void
    {
        // Expected signature computed independently:
        // printf 'date: Fri, 02 Oct 2026 08:00:00 GMT\nPOST /qontak/chat/v1/broadcasts/whatsapp/direct HTTP/1.1' \
        //   | openssl dgst -sha256 -hmac 'client-secret' -binary | base64
        $authenticator = new HmacAuthenticator('client-id', 'client-secret', static fn (): int => self::NOW);

        $request = (new Psr17Factory())->createRequest('POST', 'https://api.mekari.com/qontak/chat/v1/broadcasts/whatsapp/direct');
        $signed = $authenticator->authenticate($request);

        $this->assertSame('Fri, 02 Oct 2026 08:00:00 GMT', $signed->getHeaderLine('Date'));
        $this->assertSame(
            'hmac username="client-id", algorithm="hmac-sha256", headers="date request-line", signature="Ula9aDZCvhCxYc0Hl5WNmmWHMMQ7dn6aknpLVmjwoAw="',
            $signed->getHeaderLine('Authorization')
        );
    }

    public function test_query_string_is_part_of_request_line(): void
    {
        $authenticator = new HmacAuthenticator('client-id', 'client-secret', static fn (): int => self::NOW);
        $factory = new Psr17Factory();

        $date = 'Fri, 02 Oct 2026 08:00:00 GMT';
        $withQuery = $authenticator->sign($date, $factory->createRequest('GET', 'https://api.mekari.com/qontak/chat/v1/integrations?limit=10'));
        $withoutQuery = $authenticator->sign($date, $factory->createRequest('GET', 'https://api.mekari.com/qontak/chat/v1/integrations'));

        $expected = \base64_encode(\hash_hmac(
            'sha256',
            "date: {$date}\nGET /qontak/chat/v1/integrations?limit=10 HTTP/1.1",
            'client-secret',
            true
        ));

        $this->assertSame($expected, $withQuery);
        $this->assertNotSame($withQuery, $withoutQuery);
    }
}
