<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Auth;

use Closure;
use Psr\Http\Message\RequestInterface;

/**
 * Mekari API Gateway HMAC authentication.
 *
 * @see https://qontak.stoplight.io/docs/omnichannel-hub/3f11066e2ce6c-api-mekari-v1-0
 */
final class HmacAuthenticator implements Authenticator
{
    /**
     * @var Closure(): int
     */
    private Closure $clock;

    /**
     * @param (Closure(): int)|null $clock returns the current unix timestamp
     */
    public function __construct(
        private string $clientId,
        private string $clientSecret,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => \time();
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        $date = \gmdate('D, d M Y H:i:s \G\M\T', ($this->clock)());

        return $request
            ->withHeader('Date', $date)
            ->withHeader('Authorization', \sprintf(
                'hmac username="%s", algorithm="hmac-sha256", headers="date request-line", signature="%s"',
                $this->clientId,
                $this->sign($date, $request),
            ));
    }

    public function sign(string $date, RequestInterface $request): string
    {
        $uri = $request->getUri();
        $pathWithQuery = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');

        $payload = \sprintf("date: %s\n%s %s HTTP/1.1", $date, $request->getMethod(), $pathWithQuery);

        return \base64_encode(\hash_hmac('sha256', $payload, $this->clientSecret, true));
    }
}
