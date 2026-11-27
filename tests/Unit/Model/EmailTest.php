<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Email;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class EmailTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $email = Email::fromArray(Payloads::email(['primary' => false]));

        self::assertSame('person@example.com', $email->email);
        self::assertFalse($email->primary);
        self::assertTrue($email->verified);
        self::assertSame('private', $email->visibility);
    }

    public function testANullVisibilityIsKept(): void
    {
        self::assertNull(Email::fromArray(Payloads::email(['visibility' => null]))->visibility);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $email = Email::fromArray(Payloads::email());

        self::assertSame(Payloads::email(), $email->toArray());
        self::assertEquals($email, Email::fromArray($email->toArray()));
    }

    public function testAMissingRequiredFieldIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Email::fromArray(Payloads::without(Payloads::email(), 'verified')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build Email: field "verified" is missing or is not a boolean.', $refusal->getMessage());
    }
}
