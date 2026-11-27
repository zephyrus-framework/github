<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Support\ErrorText;

final class ErrorTextTest extends TestCase
{
    public function testEveryRunOfSpacesAndControlCharactersBecomesOneSpace(): void
    {
        self::assertSame('a b c d e', ErrorText::clean(" \r\na\t\0 b\x7fc\u{85}d   \u{9b}e\n"));
    }

    public function testTheTextIsCutAt200Characters(): void
    {
        self::assertSame(str_repeat('a', 200), ErrorText::clean(str_repeat('a', 5000)));
    }

    public function testAMultibyteCharacterOnTheBoundaryIsKeptWhole(): void
    {
        $cleaned = ErrorText::clean(str_repeat('a', 199) . "\u{20ac}\u{20ac}");

        self::assertSame(str_repeat('a', 199) . "\u{20ac}", $cleaned);
    }

    public function testInvalidUtf8IsReplacedAndTheResultIsValidUtf8(): void
    {
        $cleaned = ErrorText::clean("abc\xff\xfe def \xe2\x82");

        self::assertSame("abc\u{fffd}\u{fffd} def \u{fffd}", $cleaned);
    }

    public function testInvalidUtf8DoesNotDefeatTheCut(): void
    {
        $cleaned = ErrorText::clean(str_repeat("\xff", 300));

        self::assertSame(str_repeat("\u{fffd}", 200), $cleaned);
    }
}
