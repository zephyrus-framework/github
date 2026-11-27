<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\SocialAccount;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class SocialAccountTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $account = SocialAccount::fromArray(Payloads::socialAccount());

        self::assertSame('mastodon', $account->provider);
        self::assertSame('https://social.example.com/@person', $account->url);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $account = SocialAccount::fromArray(Payloads::socialAccount());

        self::assertSame(Payloads::socialAccount(), $account->toArray());
        self::assertEquals($account, SocialAccount::fromArray($account->toArray()));
    }

    public function testAMissingRequiredFieldIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => SocialAccount::fromArray(Payloads::without(Payloads::socialAccount(), 'url')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build SocialAccount: field "url" is missing or is not a string.', $refusal->getMessage());
    }
}
