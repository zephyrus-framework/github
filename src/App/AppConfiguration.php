<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\Http\ErrorText;

/**
 * The identity of a GitHub App: its App ID (or Client ID), its private key and, to build the
 * installation link, its slug.
 */
final readonly class AppConfiguration implements \JsonSerializable
{
    private const array KEYS = ['app_id', 'private_key', 'slug'];

    public string $privateKey;

    /**
     * @param string $appId the numeric App ID, or the Client ID
     * @param string $privateKey an unencrypted RSA private key in PEM format; literal "\n" sequences are read as newlines
     * @param ?string $slug the App's URL name, required only for the installation link
     * @throws ConfigurationException
     */
    public function __construct(
        public string $appId,
        #[\SensitiveParameter] string $privateKey,
        public ?string $slug = null,
    ) {
        if ($appId === '') {
            throw new ConfigurationException('The GitHub App configuration key "app_id" is required and cannot be empty.');
        }
        if (preg_match('/\s/', $appId) === 1) {
            throw new ConfigurationException('The GitHub App configuration key "app_id" cannot contain whitespace.');
        }
        if ($slug !== null && preg_match('/^[a-z0-9-]+\z/', $slug) !== 1) {
            throw new ConfigurationException('The GitHub App configuration key "slug" must be made of lowercase letters, digits and hyphens.');
        }
        $this->privateKey = self::normalizeKey($privateKey);
    }

    /**
     * Builds the configuration from an array such as the "github_app" section of a config file.
     *
     * @param array<string, mixed> $values the keys "app_id" (string or integer), "private_key" and optionally "slug"
     * @throws ConfigurationException
     */
    public static function fromArray(#[\SensitiveParameter] array $values): self
    {
        $unknown = array_diff(array_map(strval(...), array_keys($values)), self::KEYS);
        if ($unknown !== []) {
            throw new ConfigurationException(sprintf(
                'Unknown GitHub App configuration key "%s": expected one of "%s".',
                ErrorText::clean((string) reset($unknown)),
                implode('", "', self::KEYS)
            ));
        }
        $appId = $values['app_id'] ?? null;
        if (is_int($appId)) {
            $appId = (string) $appId;
        } elseif ($appId !== null && !is_string($appId)) {
            throw new ConfigurationException('The GitHub App configuration key "app_id" must be a string or an integer.');
        }
        $privateKey = $values['private_key'] ?? null;
        if ($privateKey !== null && !is_string($privateKey)) {
            throw new ConfigurationException('The GitHub App configuration key "private_key" must be a string.');
        }
        $slug = $values['slug'] ?? null;
        if ($slug !== null && !is_string($slug)) {
            throw new ConfigurationException('The GitHub App configuration key "slug" must be a string.');
        }
        if ($privateKey === null || trim($privateKey) === '') {
            throw new ConfigurationException('The GitHub App configuration key "private_key" is required and cannot be empty.');
        }
        return new self($appId ?? '', $privateKey, $slug);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['appId' => $this->appId, 'privateKey' => '********', 'slug' => $this->slug];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    private static function normalizeKey(#[\SensitiveParameter] string $privateKey): string
    {
        $key = str_replace('\n', "\n", trim($privateKey)) . "\n";
        if (trim($key) === '') {
            throw new ConfigurationException('The GitHub App configuration key "private_key" is required and cannot be empty.');
        }
        $resource = openssl_pkey_get_private($key, '');
        $details = $resource === false ? false : openssl_pkey_get_details($resource);
        while (openssl_error_string() !== false) {
            // drain the error queue so a later OpenSSL call cannot surface it
        }
        if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw new ConfigurationException('The GitHub App configuration key "private_key" must be an unencrypted RSA private key in PEM format.');
        }
        return $key;
    }
}
