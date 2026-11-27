<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\InvalidStateException;
use Zephyrus\GitHub\State;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;

final class StateTest extends TestCase
{
    use CatchesThrowables;

    public function testAGeneratedStateIsFortyThreeBase64UrlCharacters(): void
    {
        $state = State::generate();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}\z/', $state);
    }

    public function testTwoGeneratedStatesDiffer(): void
    {
        self::assertNotSame(State::generate(), State::generate());
    }

    public function testAMatchingStateIsAccepted(): void
    {
        $state = State::generate();

        State::verify($state, $state);

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function refusedPairs(): array
    {
        return [
            'nothing issued and nothing received' => ['', ''],
            'nothing issued and null received' => ['', null],
            'issued but none received' => ['abc', null],
            'issued but empty received' => ['abc', ''],
            'mismatch' => ['abc', 'abd'],
        ];
    }

    #[DataProvider('refusedPairs')]
    public function testAMissingOrMismatchedStateIsRefused(string $expected, ?string $received): void
    {
        $refusal = self::thrownBy(static fn () => State::verify($expected, $received));

        self::assertSame(InvalidStateException::class, $refusal::class);
        self::assertSame('The state received by the callback is missing or does not match the one issued before the redirect.', $refusal->getMessage());
    }
}
