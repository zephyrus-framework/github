<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\OrganizationMembership;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class OrganizationMembershipTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsPropertiesWithAnOrganizationAccount(): void
    {
        $membership = OrganizationMembership::fromArray(Payloads::membership());

        self::assertSame('active', $membership->state);
        self::assertSame('admin', $membership->role);
        self::assertSame(2001, $membership->organization->id);
        self::assertSame('acme', $membership->organization->login);
        self::assertTrue($membership->organization->isOrganization());
    }

    public function testItRoundTripsThroughToArrayAsGitHubSentIt(): void
    {
        $membership = OrganizationMembership::fromArray(Payloads::membership());

        self::assertSame(Payloads::membership(), $membership->toArray());
        self::assertEquals($membership, OrganizationMembership::fromArray($membership->toArray()));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function memberships(): array
    {
        return [
            'active admin' => ['active', 'admin', true],
            'pending admin' => ['pending', 'admin', false],
            'active member' => ['active', 'member', false],
        ];
    }

    #[DataProvider('memberships')]
    public function testOnlyAnActiveAdminMembershipIsActiveAdmin(string $state, string $role, bool $activeAdmin): void
    {
        $membership = OrganizationMembership::fromArray(Payloads::membership(['state' => $state, 'role' => $role]));

        self::assertSame($activeAdmin, $membership->isActiveAdmin());
    }

    public function testAMembershipWithoutOrganizationIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => OrganizationMembership::fromArray(Payloads::without(Payloads::membership(), 'organization')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build OrganizationMembership: field "organization" is missing or is not an object.', $refusal->getMessage());
    }
}
