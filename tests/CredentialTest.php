<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Tests;

use PHPUnit\Framework\TestCase;
use Inisiatif\WhatsappQontakPhp\Credential;

final class CredentialTest extends TestCase
{
    public function test_to_array_credential(): void
    {
        $credential = new Credential('username', 'password', 'clientId', 'secret');

        $this->assertSame(
            [
                'username' => 'username',
                'password' => 'password',
                'client_id' => 'clientId',
                'client_secret' => 'secret',
            ],
            $credential->toArray()
        );
    }

    public function test_get_oauth_credential(): void
    {
        $credential = new Credential('username', 'password', 'clientId', 'secret');

        $this->assertSame(
            [
                'username' => 'username',
                'password' => 'password',
                'client_id' => 'clientId',
                'client_secret' => 'secret',
                'grant_type' => 'password',
            ],
            $credential->getOAuthCredential()
        );
    }

    public function test_create_from_array_credentials(): void
    {
        $config = [
            'username' => 'username',
            'password' => 'password',
            'client_id' => 'clientId',
            'client_secret' => 'secret',
        ];

        $credential = Credential::fromArray($config);

        $this->assertSame($config, $credential->toArray());
    }

    public function test_four_argument_constructor_keeps_legacy_oauth(): void
    {
        $credential = new Credential('username', 'password', 'clientId', 'secret');

        $this->assertSame(Credential::AUTH_OAUTH, $credential->getAuthMode());
        $this->assertFalse($credential->usesHmac());
    }

    public function test_create_hmac_credential(): void
    {
        $credential = Credential::hmac('clientId', 'secret');

        $this->assertTrue($credential->usesHmac());
        $this->assertSame('clientId', $credential->getClientId());
        $this->assertSame('secret', $credential->getClientSecret());
    }

    public function test_from_array_without_username_uses_hmac(): void
    {
        $credential = Credential::fromArray([
            'username' => null,
            'password' => null,
            'client_id' => 'clientId',
            'client_secret' => 'secret',
        ]);

        $this->assertTrue($credential->usesHmac());
    }

    public function test_from_array_auth_key_forces_hmac(): void
    {
        $credential = Credential::fromArray([
            'auth' => 'hmac',
            'username' => 'username',
            'password' => 'password',
            'client_id' => 'clientId',
            'client_secret' => 'secret',
        ]);

        $this->assertTrue($credential->usesHmac());
    }

    public function test_from_array_oauth_requires_username(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Credential::fromArray([
            'auth' => 'oauth',
            'client_id' => 'clientId',
            'client_secret' => 'secret',
        ]);
    }

    public function test_from_array_requires_client_secret(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Credential::fromArray([
            'client_id' => 'clientId',
            'client_secret' => '',
        ]);
    }
}
