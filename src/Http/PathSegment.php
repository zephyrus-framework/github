<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Http;

/**
 * Validates the values interpolated into an API path, before any request is sent.
 *
 * @internal
 */
final class PathSegment
{
    private function __construct()
    {
    }

    /**
     * Returns a user, organization or repository owner login once validated and URL-encoded: a
     * managed user's login may hold an underscore, and a bot's ends with "[bot]".
     *
     * @param string $role what the value is, as the refusal names it ("repository owner", "user login")
     * @throws \InvalidArgumentException
     */
    public static function login(string $value, string $role): string
    {
        if (preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9_-]{0,37}[A-Za-z0-9])?(?:\[bot\])?\z/', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                'The %s must be 1 to 39 ASCII letters, digits, hyphens or underscores, neither first nor last, optionally followed by "[bot]".',
                $role,
            ));
        }
        return rawurlencode($value);
    }

    /**
     * Returns a repository name once validated.
     *
     * @throws \InvalidArgumentException
     */
    public static function repository(string $value): string
    {
        if ($value === '.' || $value === '..' || preg_match('/^[A-Za-z0-9._-]{1,100}\z/', $value) !== 1) {
            throw new \InvalidArgumentException('The repository name must be 1 to 100 ASCII letters, digits, ".", "_" or "-", and cannot be "." or "..".');
        }
        return $value;
    }

    /**
     * Returns a git ref (branch, tag or commit) once validated, each segment URL-encoded and its slashes kept.
     *
     * @throws \InvalidArgumentException
     */
    public static function ref(string $value): string
    {
        $segments = explode('/', $value);
        $invalidSegments = array_filter($segments, static fn (string $segment): bool => in_array($segment, ['', '.', '..'], true));
        if (strlen($value) > 255 || preg_match('/[\p{Cc}\p{Z}]/u', $value) !== 0 || $invalidSegments !== []) {
            throw new \InvalidArgumentException('The git ref must be 1 to 255 bytes of UTF-8 without whitespace or control characters, and cannot have an empty, "." or ".." segment between slashes.');
        }
        return implode('/', array_map(rawurlencode(...), $segments));
    }
}
