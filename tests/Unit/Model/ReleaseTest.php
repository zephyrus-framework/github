<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Release;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class ReleaseTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $release = Release::fromArray(Payloads::release(['prerelease' => true]));

        self::assertSame(4001, $release->id);
        self::assertSame('v1.2.0', $release->tagName);
        self::assertSame('main', $release->targetCommitish);
        self::assertFalse($release->draft);
        self::assertTrue($release->prerelease);
        self::assertSame('https://github.com/acme/widget/releases/tag/v1.2.0', $release->htmlUrl);
        self::assertSame('2030-01-15T10:00:00+00:00', $release->createdAt->format(DATE_ATOM));
        self::assertSame('Widget 1.2.0', $release->name);
        self::assertSame('Faster widgets.', $release->body);
        self::assertSame('2030-01-15T10:05:00+00:00', $release->publishedAt?->format(DATE_ATOM));
        self::assertSame('octo-example', $release->author?->login);
    }

    public function testADraftHasNoPublicationDateAndOptionalFieldsMayBeNull(): void
    {
        $release = Release::fromArray(Payloads::release(['draft' => true, 'published_at' => null, 'name' => null, 'body' => null, 'author' => null]));

        self::assertTrue($release->draft);
        self::assertSame([null, null, null, null], [$release->publishedAt, $release->name, $release->body, $release->author]);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $release = Release::fromArray(Payloads::release());

        self::assertSame(Payloads::release(), $release->toArray());
        self::assertEquals($release, Release::fromArray($release->toArray()));
    }

    public function testAMissingCreationDateIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Release::fromArray(Payloads::without(Payloads::release(), 'created_at')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build Release: field "created_at" is missing or is not an ISO 8601 date.', $refusal->getMessage());
    }
}
