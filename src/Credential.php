<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp;

use Webmozart\Assert\Assert;

final class Credential
{
    /**
     * Mekari API Gateway, HMAC signed request (current Qontak API).
     */
    public const AUTH_HMAC = 'hmac';

    /**
     * Legacy Qontak OAuth password grant (service-chat.qontak.com, deprecated).
     */
    public const AUTH_OAUTH = 'oauth';

    private string $authMode;

    /**
     * Passing a non empty username and password keeps the legacy OAuth flow for backward compatibility.
     * Use Credential::hmac() for the Mekari API Gateway.
     */
    public function __construct(
        private string $username,
        private string $password,
        private string $clientId,
        private string $clientSecret,
        ?string $authMode = null,
    ) {
        $this->authMode = $authMode ?? ($username !== '' && $password !== '' ? self::AUTH_OAUTH : self::AUTH_HMAC);

        Assert::inArray($this->authMode, [self::AUTH_HMAC, self::AUTH_OAUTH]);
    }

    public static function hmac(string $clientId, string $clientSecret): self
    {
        Assert::stringNotEmpty($clientId);
        Assert::stringNotEmpty($clientSecret);

        return new self('', '', $clientId, $clientSecret, self::AUTH_HMAC);
    }

    /**
     * Accepted keys: client_id, client_secret, and optionally auth ("hmac" or "oauth"), username, password.
     */
    public static function fromArray(array $data): self
    {
        Assert::keyExists($data, 'client_id');
        Assert::keyExists($data, 'client_secret');
        Assert::stringNotEmpty($data['client_id']);
        Assert::stringNotEmpty($data['client_secret']);

        $username = self::optionalString($data, 'username');
        $password = self::optionalString($data, 'password');
        $authMode = self::optionalString($data, 'auth');

        if ($authMode === self::AUTH_OAUTH) {
            Assert::stringNotEmpty($username, 'The "username" is required for oauth authentication.');
            Assert::stringNotEmpty($password, 'The "password" is required for oauth authentication.');
        }

        return new self($username, $password, $data['client_id'], $data['client_secret'], $authMode === '' ? null : $authMode);
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getClientSecret(): string
    {
        return $this->clientSecret;
    }

    public function getAuthMode(): string
    {
        return $this->authMode;
    }

    public function usesHmac(): bool
    {
        return $this->authMode === self::AUTH_HMAC;
    }

    public function toArray(): array
    {
        return [
            'username' => $this->getUsername(),
            'password' => $this->getPassword(),
            'client_id' => $this->getClientId(),
            'client_secret' => $this->getClientSecret(),
        ];
    }

    /**
     * Payload of the legacy OAuth password grant.
     */
    public function getOAuthCredential(): array
    {
        return $this->toArray() + [
            'grant_type' => 'password',
        ];
    }

    private static function optionalString(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        if ($value === null) {
            return '';
        }

        Assert::string($value, \sprintf('The "%s" must be a string.', $key));

        return $value;
    }
}
