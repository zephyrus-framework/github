<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\App;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\App\Installation;
use Zephyrus\GitHub\App\InstallationToken;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class InstallationTest extends TestCase
{
    use CatchesThrowables;

    public function testAnInstallationIsBuiltFromGitHubsObject(): void
    {
        $payload = self::installation(['suspended_at' => '2030-02-01T08:00:00Z']);

        $installation = Installation::fromArray($payload);

        self::assertSame(77, $installation->id);
        self::assertSame('acme', $installation->account->login);
        self::assertSame('selected', $installation->repositorySelection);
        self::assertSame(['contents' => 'read', 'issues' => 'write'], $installation->permissions);
        self::assertSame('2030-02-01T08:00:00+00:00', $installation->suspendedAt?->format('c'));
        self::assertTrue($installation->isSuspended());
        self::assertSame($payload, $installation->toArray());
    }

    public function testAnActiveInstallationIsNotSuspended(): void
    {
        $installation = Installation::fromArray(self::installation());

        self::assertNull($installation->suspendedAt);
        self::assertFalse($installation->isSuspended());
    }

    public function testAnInstallationWithoutAnAccountIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Installation::fromArray(Payloads::without(self::installation(), 'account')));

        self::assertInstanceOf(UnexpectedResponseException::class, $refusal);
        self::assertSame('Cannot build Installation: field "account" is missing or is not an object.', $refusal->getMessage());
    }

    public function testAPermissionLevelThatIsNotAStringIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Installation::fromArray(self::installation(['permissions' => ['contents' => true]])));

        self::assertInstanceOf(UnexpectedResponseException::class, $refusal);
        self::assertSame('Cannot build Installation: field "permissions.contents" is missing or is not a string.', $refusal->getMessage());
    }

    public function testAnInstallationTokenIsBuiltFromGitHubsObject(): void
    {
        $token = InstallationToken::fromArray(self::token());

        self::assertSame('ghs_exampleInstallationToken', $token->token);
        self::assertSame('2030-03-17T17:50:00+00:00', $token->expiresAt->format('c'));
        self::assertSame(['contents' => 'read'], $token->permissions);
        self::assertSame('all', $token->repositorySelection);
    }

    public function testTheRepositorySelectionOfATokenIsOptional(): void
    {
        $token = InstallationToken::fromArray(Payloads::without(self::token(), 'repository_selection'));

        self::assertNull($token->repositorySelection);
    }

    public function testATokenWithoutAnExpiryIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => InstallationToken::fromArray(Payloads::without(self::token(), 'expires_at')));

        self::assertInstanceOf(UnexpectedResponseException::class, $refusal);
        self::assertSame('Cannot build InstallationToken: field "expires_at" is missing or is not an ISO 8601 date.', $refusal->getMessage());
    }

    public function testADumpNeverShowsTheToken(): void
    {
        $token = InstallationToken::fromArray(self::token());

        ob_start();
        var_dump($token);
        $dumped = print_r($token, true) . (string) ob_get_clean();

        self::assertStringNotContainsString('ghs_exampleInstallationToken', $dumped);
    }

    public function testJsonEncodingMasksTheToken(): void
    {
        $encoded = json_decode(json_encode(InstallationToken::fromArray(self::token()), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('********', $encoded['token']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function installation(array $overrides = []): array
    {
        return array_replace([
            'id' => 77,
            'account' => Payloads::account(),
            'repository_selection' => 'selected',
            'permissions' => ['contents' => 'read', 'issues' => 'write'],
            'suspended_at' => null,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private static function token(): array
    {
        return [
            'token' => 'ghs_exampleInstallationToken',
            'expires_at' => '2030-03-17T17:50:00Z',
            'permissions' => ['contents' => 'read'],
            'repository_selection' => 'all',
        ];
    }
}
