<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Support;

/**
 * Encodes bytes as base64url without padding (RFC 4648, section 5), as JWT and PKCE require.
 *
 * @internal
 */
final class Base64Url
{
    private function __construct()
    {
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
