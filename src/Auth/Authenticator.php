<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Auth;

use Psr\Http\Message\RequestInterface;

interface Authenticator
{
    /**
     * Return the request with authentication headers applied.
     */
    public function authenticate(RequestInterface $request): RequestInterface;
}
