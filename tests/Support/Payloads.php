<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Support;

/**
 * Valid GitHub JSON objects, as decoded arrays, with neutral data. Each takes overrides.
 */
final class Payloads
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function user(array $overrides = []): array
    {
        return array_replace([
            'login' => 'octo-example',
            'id' => 1001,
            'node_id' => 'U_kgDOAAAD6Q',
            'avatar_url' => 'https://avatars.example.com/u/1001',
            'html_url' => 'https://github.com/octo-example',
            'type' => 'User',
            'site_admin' => false,
            'name' => 'Example Person',
            'company' => 'Example Inc.',
            'blog' => 'https://example.com',
            'location' => 'Example City',
            'email' => 'person@example.com',
            'bio' => 'Writes examples.',
            'twitter_username' => 'example',
            'public_repos' => 3,
            'created_at' => '2030-01-15T10:00:00Z',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function account(array $overrides = []): array
    {
        return array_replace([
            'login' => 'acme',
            'id' => 2001,
            'node_id' => 'O_kgDOAAAH0Q',
            'avatar_url' => 'https://avatars.example.com/u/2001',
            'type' => 'Organization',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function organization(array $overrides = []): array
    {
        return array_replace([
            'login' => 'acme',
            'id' => 2001,
            'node_id' => 'O_kgDOAAAH0Q',
            'avatar_url' => 'https://avatars.example.com/u/2001',
            'html_url' => 'https://github.com/acme',
            'description' => 'An example organization.',
            'name' => 'Acme',
            'company' => null,
            'blog' => 'https://acme.example.com',
            'location' => 'Example City',
            'email' => 'hello@acme.example.com',
            'twitter_username' => 'acme',
            'is_verified' => true,
            'public_repos' => 12,
        ], $overrides);
    }

    /**
     * Returns the authenticated user's active admin membership in the "acme" organization.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function membership(array $overrides = []): array
    {
        return array_replace([
            'url' => 'https://api.github.com/orgs/acme/memberships/octo-example',
            'state' => 'active',
            'role' => 'admin',
            'organization_url' => 'https://api.github.com/orgs/acme',
            'organization' => self::without(self::account(), 'type'),
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function email(array $overrides = []): array
    {
        return array_replace([
            'email' => 'person@example.com',
            'primary' => true,
            'verified' => true,
            'visibility' => 'private',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function socialAccount(array $overrides = []): array
    {
        return array_replace([
            'provider' => 'mastodon',
            'url' => 'https://social.example.com/@person',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function repository(array $overrides = []): array
    {
        return array_replace([
            'id' => 3001,
            'node_id' => 'R_kgDOAAALuQ',
            'name' => 'widget',
            'full_name' => 'acme/widget',
            'private' => true,
            'owner' => self::account(),
            'html_url' => 'https://github.com/acme/widget',
            'description' => 'An example widget.',
            'fork' => false,
            'url' => 'https://api.github.com/repos/acme/widget',
            'archived' => false,
            'disabled' => false,
            'is_template' => false,
            'visibility' => 'private',
            'default_branch' => 'main',
            'permissions' => ['admin' => true, 'push' => true, 'pull' => true],
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function branch(array $overrides = []): array
    {
        return array_replace([
            'name' => 'main',
            'commit' => [
                'sha' => '6dcb09b5b57875f334f61aebed695e2e4193db5e',
                'url' => 'https://api.github.com/repos/acme/widget/commits/6dcb09b5b57875f334f61aebed695e2e4193db5e',
            ],
            'protected' => true,
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function release(array $overrides = []): array
    {
        return array_replace([
            'id' => 4001,
            'html_url' => 'https://github.com/acme/widget/releases/tag/v1.2.0',
            'tag_name' => 'v1.2.0',
            'target_commitish' => 'main',
            'name' => 'Widget 1.2.0',
            'body' => 'Faster widgets.',
            'draft' => false,
            'prerelease' => false,
            'created_at' => '2030-01-15T10:00:00Z',
            'published_at' => '2030-01-15T10:05:00Z',
            'author' => self::account(['login' => 'octo-example', 'id' => 1001, 'type' => 'User']),
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function issue(array $overrides = []): array
    {
        return array_replace([
            'id' => 5001,
            'number' => 42,
            'title' => 'Broken build',
            'state' => 'open',
            'html_url' => 'https://github.com/acme/widget/issues/42',
            'body' => 'The build fails on main.',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function installation(array $overrides = []): array
    {
        return array_replace([
            'id' => 77,
            'account' => self::account(),
            'repository_selection' => 'selected',
            'permissions' => ['contents' => 'read', 'issues' => 'write'],
            'suspended_at' => null,
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function installationToken(array $overrides = []): array
    {
        return array_replace([
            'token' => 'ghs_exampleInstallationToken',
            'expires_at' => '2030-03-17T17:50:00Z',
            'permissions' => ['contents' => 'read'],
            'repository_selection' => 'all',
        ], $overrides);
    }

    /**
     * Returns the payload without the given fields.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function without(array $payload, string ...$fields): array
    {
        return array_diff_key($payload, array_flip($fields));
    }
}
