<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\User;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class UserTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $user = User::fromArray(Payloads::user());

        self::assertSame(1001, $user->id);
        self::assertSame('octo-example', $user->login);
        self::assertSame('U_kgDOAAAD6Q', $user->nodeId);
        self::assertSame('User', $user->type);
        self::assertSame('https://avatars.example.com/u/1001', $user->avatarUrl);
        self::assertSame('https://github.com/octo-example', $user->htmlUrl);
        self::assertSame('Example Person', $user->name);
        self::assertSame('person@example.com', $user->email);
        self::assertSame('Example Inc.', $user->company);
        self::assertSame('https://example.com', $user->blog);
        self::assertSame('Example City', $user->location);
        self::assertSame('Writes examples.', $user->bio);
        self::assertSame('example', $user->twitterUsername);
    }

    public function testOptionalFieldsAreNullWhenAbsent(): void
    {
        $user = User::fromArray(Payloads::without(Payloads::user(), 'name', 'email', 'company', 'blog', 'location', 'bio', 'twitter_username'));

        self::assertSame([null, null, null, null, null, null, null], [$user->name, $user->email, $user->company, $user->blog, $user->location, $user->bio, $user->twitterUsername]);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $user = User::fromArray(Payloads::user());

        self::assertSame(Payloads::user(), $user->toArray());
        self::assertEquals($user, User::fromArray($user->toArray()));
    }

    public function testAMissingRequiredFieldIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => User::fromArray(Payloads::without(Payloads::user(), 'node_id')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build User: field "node_id" is missing or is not a string.', $refusal->getMessage());
    }
}
