<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Account;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class AccountTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $account = Account::fromArray(Payloads::account());

        self::assertSame(2001, $account->id);
        self::assertSame('acme', $account->login);
        self::assertSame('Organization', $account->type);
        self::assertSame('https://avatars.example.com/u/2001', $account->avatarUrl);
        self::assertTrue($account->isOrganization());
    }

    public function testAUserIsNotAnOrganizationAndMayHaveNoAvatar(): void
    {
        $account = Account::fromArray(Payloads::without(Payloads::account(['type' => 'User']), 'avatar_url'));

        self::assertFalse($account->isOrganization());
        self::assertNull($account->avatarUrl);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $account = Account::fromArray(Payloads::account());

        self::assertSame(Payloads::account(), $account->toArray());
        self::assertEquals($account, Account::fromArray($account->toArray()));
    }

    public function testAMissingRequiredFieldIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Account::fromArray(Payloads::without(Payloads::account(), 'type')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build Account: field "type" is missing or is not a string.', $refusal->getMessage());
    }
}
