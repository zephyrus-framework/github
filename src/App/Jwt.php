<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use Zephyrus\GitHub\Exception\GitHubException;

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
            'iss' => ctype_digit($configuration->appId) ? (int) $configuration->appId : $configuration->appId,
        ];
        $signingInput = self::encode($header) . '.' . self::encode($payload);
        $key = openssl_pkey_get_private($configuration->privateKey, '');
        $signature = '';
        if ($key === false || !openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new GitHubException('Unable to sign the GitHub App JWT.');
        }
        return $signingInput . '.' . self::base64Url($signature);
    }

    /**
     * @param array<string, mixed> $segment
     */
    private static function encode(array $segment): string
    {
        return self::base64Url(json_encode($segment, JSON_THROW_ON_ERROR));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
