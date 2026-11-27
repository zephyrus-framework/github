<?php

declare(strict_types=1);

namespace Zephyrus\GitHub;

use Zephyrus\GitHub\Exception\InvalidStateException;
use Zephyrus\GitHub\Http\Base64Url;

/**
 * The anti-forgery state carried through an OAuth or App installation redirect.
 */
final class State
{
    private function __construct()
    {
    }

    /**
     * Returns a new unguessable state (32 random bytes, base64url without padding).
     */
    public static function generate(): string
    {
        return Base64Url::encode(random_bytes(32));
    }

    /**
     * Checks the state received by a callback against the one issued before the redirect.
     *
     * @throws InvalidStateException when either side is empty or they differ
     */
    public static function verify(
        #[\SensitiveParameter] string $expected,
        #[\SensitiveParameter] ?string $received,
    ): void {
        // An empty expected value means nothing was issued: two empty sides must never match.
        if ($expected === '' || $received === null || $received === '' || !hash_equals($expected, $received)) {
            throw new InvalidStateException('The state received by the callback is missing or does not match the one issued before the redirect.');
        }
    }
}
