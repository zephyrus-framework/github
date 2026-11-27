<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Payload;
use Zephyrus\GitHub\Model\User;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;

final class PayloadTest extends TestCase
{
    use CatchesThrowables;

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function refusedRequiredFields(): array
    {
        return [
            'integer given as a string' => ['int', '7', 'an integer'],
            'string given as an integer' => ['string', 7, 'a string'],
            'empty string where one is required' => ['nonEmptyString', '', 'a non-empty string'],
            'boolean given as an integer' => ['bool', 1, 'a boolean'],
            'object given as a list' => ['object', ['a', 'b'], 'an object'],
            'date with a day that does not exist' => ['date', '2030-02-30T10:00:00Z', 'an ISO 8601 date'],
            'date given as a relative expression' => ['date', 'tomorrow', 'an ISO 8601 date'],
            'date without time' => ['date', '2030-01-15', 'an ISO 8601 date'],
        ];
    }

    #[DataProvider('refusedRequiredFields')]
    public function testAMistypedRequiredFieldIsRefusedNamingTheModelAndTheField(string $reader, mixed $value, string $type): void
    {
        $payload = new Payload(User::class, ['field' => $value]);

        $refusal = self::thrownBy(static fn () => $payload->{$reader}('field'));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame(sprintf('Cannot build User: field "field" is missing or is not %s.', $type), $refusal->getMessage());
    }

    public function testAMissingRequiredFieldIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => new Payload(User::class, [])->string('login'));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build User: field "login" is missing or is not a string.', $refusal->getMessage());
    }

    public function testANestedFieldIsNamedWithItsParent(): void
    {
        $payload = new Payload(User::class, ['commit' => ['url' => 'https://api.github.com/x']]);

        $refusal = self::thrownBy(static fn () => $payload->nested('commit')->string('sha'));

        self::assertSame('Cannot build User: field "commit.sha" is missing or is not a string.', $refusal->getMessage());
    }

    public function testAStringMapKeepsEveryKeyAndValue(): void
    {
        $payload = new Payload(User::class, ['permissions' => ['contents' => 'read', 'issues' => 'write']]);

        self::assertSame(['contents' => 'read', 'issues' => 'write'], $payload->stringMap('permissions'));
    }

    public function testAStringMapNamesTheEntryThatIsNotAString(): void
    {
        $payload = new Payload(User::class, ['permissions' => ['contents' => 'read', "issues\nForged" => true]]);

        $refusal = self::thrownBy(static fn () => $payload->stringMap('permissions'));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build User: field "permissions.issues Forged" is missing or is not a string.', $refusal->getMessage());
    }

    public function testAnIso8601DateInUtcIsParsed(): void
    {
        $date = new Payload(User::class, ['created_at' => '2030-01-15T10:00:00Z'])->date('created_at');

        self::assertSame('2030-01-15T10:00:00+00:00', $date->format(DATE_ATOM));
    }

    public function testAnEmptyObjectIsAnObject(): void
    {
        self::assertSame([], new Payload(User::class, ['permissions' => []])->object('permissions'));
    }

    public function testAbsentOrNullOptionalFieldsAreNull(): void
    {
        $payload = new Payload(User::class, ['bio' => null]);

        self::assertNull($payload->optionalString('bio'));
        self::assertNull($payload->optionalString('name'));
        self::assertNull($payload->optionalInt('expires_in'));
        self::assertNull($payload->optionalBool('is_verified'));
        self::assertNull($payload->optionalDate('published_at'));
        self::assertNull($payload->optionalObject('author'));
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function refusedOptionalFields(): array
    {
        return [
            'string given as an integer' => ['optionalString', 7, 'a string'],
            'integer given as a string' => ['optionalInt', '28800', 'an integer'],
            'boolean given as a string' => ['optionalBool', 'true', 'a boolean'],
            'date that is not one' => ['optionalDate', '15/01/2030', 'an ISO 8601 date'],
            'object given as a string' => ['optionalObject', 'octo', 'an object'],
        ];
    }

    #[DataProvider('refusedOptionalFields')]
    public function testAMistypedOptionalFieldIsRefused(string $reader, mixed $value, string $type): void
    {
        $payload = new Payload(User::class, ['field' => $value]);

        $refusal = self::thrownBy(static fn () => $payload->{$reader}('field'));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame(sprintf('Cannot build User: field "field" is neither null nor %s.', $type), $refusal->getMessage());
    }
}
