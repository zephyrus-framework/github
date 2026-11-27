<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Support\Base64Url;

/**
 * Signs the RS256 JSON Web Token an App presents to authenticate as itself.
 *
 * @internal
 */
final class Jwt
{
    private const int BACKDATE_SECONDS = 60;
    private const int LIFETIME_SECONDS = 540;

    private function __construct()
    {
    }

    /**
     * @throws GitHubException when the token cannot be signed
     */
    public static function create(AppConfiguration $configuration, \DateTimeImmutable $now): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $payload = [
            'iat' => $now->getTimestamp() - self::BACKDATE_SECONDS,
            'exp' => $now->getTimestamp() + self::LIFETIME_SECONDS,
            'iss' => preg_match('/^\d+\z/', $configuration->appId) === 1 ? (int) $configuration->appId : $configuration->appId,
        ];
        $signingInput = self::encode($header) . '.' . self::encode($payload);
        $key = openssl_pkey_get_private($configuration->privateKey, '');
        $signature = '';
        if ($key === false || !openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new GitHubException('Unable to sign the GitHub App JWT.');
        }
        return $signingInput . '.' . Base64Url::encode($signature);
    }

    /**
     * @param array<string, mixed> $segment
     */
    private static function encode(array $segment): string
    {
        return Base64Url::encode(json_encode($segment, JSON_THROW_ON_ERROR));
    }
}
