<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Auth;

/**
 * Authenticator holding state (e.g. an access token) that can be discarded after the API answers 401.
 */
interface RefreshableAuthenticator extends Authenticator
{
    public function invalidate(): void;
}
