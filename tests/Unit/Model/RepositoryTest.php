<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Repository;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class RepositoryTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $repository = Repository::fromArray(Payloads::repository(['archived' => true]));

        self::assertSame(3001, $repository->id);
        self::assertSame('R_kgDOAAALuQ', $repository->nodeId);
        self::assertSame('widget', $repository->name);
        self::assertSame('acme/widget', $repository->fullName);
        self::assertSame('acme', $repository->owner->login);
        self::assertTrue($repository->owner->isOrganization());
        self::assertTrue($repository->private);
        self::assertSame('private', $repository->visibility);
        self::assertFalse($repository->fork);
        self::assertTrue($repository->archived);
        self::assertFalse($repository->disabled);
        self::assertFalse($repository->isTemplate);
        self::assertSame('main', $repository->defaultBranch);
        self::assertSame('https://github.com/acme/widget', $repository->htmlUrl);
        self::assertSame('https://api.github.com/repos/acme/widget', $repository->url);
        self::assertSame('An example widget.', $repository->description);
    }

    public function testANullDescriptionIsKept(): void
    {
        self::assertNull(Repository::fromArray(Payloads::repository(['description' => null]))->description);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $repository = Repository::fromArray(Payloads::repository());

        self::assertSame(Payloads::repository(), $repository->toArray());
        self::assertEquals($repository, Repository::fromArray($repository->toArray()));
    }

    public function testAMissingOwnerIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Repository::fromArray(Payloads::without(Payloads::repository(), 'owner')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build Repository: field "owner" is missing or is not an object.', $refusal->getMessage());
    }
}
