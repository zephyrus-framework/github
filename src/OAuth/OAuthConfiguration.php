<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\OAuth;

use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\Support\ConfigurationArray;

/**
 * The credentials and callback URL of a GitHub OAuth application.
 */
final readonly class OAuthConfiguration implements \JsonSerializable
{
    private const array KEYS = ['client_id', 'client_secret', 'redirect_uri'];
    private const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * @param string $redirectUri the absolute callback URL registered with GitHub, https (http only on a loopback host)
     * @throws ConfigurationException
     */
    public function __construct(
        public string $clientId,
        #[\SensitiveParameter] public string $clientSecret,
        public string $redirectUri,
    ) {
        if (trim($clientId) === '') {
            throw new ConfigurationException('The GitHub OAuth configuration key "client_id" must not be empty.');
        }
        if (trim($clientSecret) === '') {
            throw new ConfigurationException('The GitHub OAuth configuration key "client_secret" must not be empty.');
        }
        self::assertRedirectUri($redirectUri);
    }

    /**
     * Builds the configuration from the keys client_id, client_secret and redirect_uri, all required,
     * each in snake_case or camelCase (clientId).
     *
     * @param array<array-key, mixed> $values
     * @throws ConfigurationException
     */
    public static function fromArray(#[\SensitiveParameter] array $values): self
    {
        $read = ConfigurationArray::read('GitHub OAuth', $values, self::KEYS);
        return new self($read->string('client_id'), $read->string('client_secret'), $read->string('redirect_uri'));
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId, 'clientSecret' => '********', 'redirectUri' => $this->redirectUri];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    private static function assertRedirectUri(string $uri): void
    {
        $parts = preg_match('/[\x00-\x20\x7f]/', $uri) === 1 ? false : parse_url($uri);
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        if (!is_array($parts) || $scheme === '' || $host === '') {
            throw new ConfigurationException('The GitHub OAuth configuration key "redirect_uri" must be an absolute URL such as https://app.example.com/github/callback.');
        }
        if (isset($parts['fragment']) || str_contains($uri, '#')) {
            throw new ConfigurationException('The GitHub OAuth configuration key "redirect_uri" must not contain a fragment.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new ConfigurationException('The GitHub OAuth configuration key "redirect_uri" must not contain user information.');
        }
        $loopback = in_array($host, self::LOOPBACK_HOSTS, true);
        if ($scheme !== 'https' && !($scheme === 'http' && $loopback)) {
            throw new ConfigurationException('The GitHub OAuth configuration key "redirect_uri" must use https (http is accepted only for localhost, 127.0.0.1 and [::1]).');
        }
    }
}
