<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Organization;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class OrganizationTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $organization = Organization::fromArray(Payloads::organization());

        self::assertSame(2001, $organization->id);
        self::assertSame('acme', $organization->login);
        self::assertSame('O_kgDOAAAH0Q', $organization->nodeId);
        self::assertSame('https://avatars.example.com/u/2001', $organization->avatarUrl);
        self::assertSame('https://github.com/acme', $organization->htmlUrl);
        self::assertTrue($organization->isVerified);
        self::assertSame('Acme', $organization->name);
        self::assertSame('An example organization.', $organization->description);
        self::assertSame('hello@acme.example.com', $organization->email);
        self::assertNull($organization->company);
        self::assertSame('https://acme.example.com', $organization->blog);
        self::assertSame('Example City', $organization->location);
        self::assertSame('acme', $organization->twitterUsername);
    }

    public function testAnAbsentVerificationMeansNotVerifiedAndOptionalFieldsAreNull(): void
    {
        $organization = Organization::fromArray(Payloads::without(Payloads::organization(), 'is_verified', 'name', 'description', 'email', 'company', 'blog', 'location', 'twitter_username'));

        self::assertFalse($organization->isVerified);
        self::assertSame([null, null, null, null, null, null, null], [$organization->name, $organization->description, $organization->email, $organization->company, $organization->blog, $organization->location, $organization->twitterUsername]);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $organization = Organization::fromArray(Payloads::organization());

        self::assertSame(Payloads::organization(), $organization->toArray());
        self::assertEquals($organization, Organization::fromArray($organization->toArray()));
    }

    public function testAMissingRequiredFieldIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Organization::fromArray(Payloads::without(Payloads::organization(), 'html_url')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build Organization: field "html_url" is missing or is not a string.', $refusal->getMessage());
    }
}
