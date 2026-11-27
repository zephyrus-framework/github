<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Http\PathSegment;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;

final class PathSegmentTest extends TestCase
{
    use CatchesThrowables;

    /**
     * @return array<string, array{string, string}>
     */
    public static function validLogins(): array
    {
        return [
            'one character' => ['a', 'a'],
            'thirty-nine characters' => [str_repeat('a', 39), str_repeat('a', 39)],
            'inner hyphen' => ['acme-corp', 'acme-corp'],
            'digits' => ['acme42', 'acme42'],
            'managed user with an underscore' => ['mona-cat_octo', 'mona-cat_octo'],
            'bot' => ['dependabot[bot]', 'dependabot%5Bbot%5D'],
            'bot with thirty-nine characters before the suffix' => [str_repeat('a', 39) . '[bot]', str_repeat('a', 39) . '%5Bbot%5D'],
        ];
    }

    #[DataProvider('validLogins')]
    public function testAValidLoginIsReturnedUrlEncoded(string $login, string $encoded): void
    {
        self::assertSame($encoded, PathSegment::login($login, 'repository owner'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidLogins(): array
    {
        return [
            'empty' => [''],
            'forty characters' => [str_repeat('a', 40)],
            'leading hyphen' => ['-acme'],
            'trailing hyphen' => ['acme-'],
            'leading underscore' => ['_acme'],
            'trailing underscore' => ['acme_'],
            'trailing newline' => ["acme\n"],
            'inner space' => ['ac me'],
            'path traversal' => ['../acme'],
            'dot' => ['ac.me'],
            'percent-encoded slash' => ['acme%2Fwidget'],
            'non-ASCII letter' => ["acm\u{e9}"],
            'bot suffix alone' => ['[bot]'],
            'bot suffix in the middle' => ['ac[bot]me'],
            'bot suffix twice' => ['acme[bot][bot]'],
            'another bracketed suffix' => ['acme[app]'],
            'forty characters before the bot suffix' => [str_repeat('a', 40) . '[bot]'],
        ];
    }

    #[DataProvider('invalidLogins')]
    public function testAnInvalidLoginIsRefusedNamingItsRole(string $login): void
    {
        $refusal = self::thrownBy(static fn () => PathSegment::login($login, 'repository owner'));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The repository owner must be 1 to 39 ASCII letters, digits, hyphens or underscores, neither first nor last, optionally followed by "[bot]".', $refusal->getMessage());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validRepositories(): array
    {
        return [
            'one character' => ['a'],
            'one hundred characters' => [str_repeat('a', 100)],
            'leading dot' => ['.github'],
            'dots, underscores and hyphens' => ['widget.core_v2-beta'],
        ];
    }

    #[DataProvider('validRepositories')]
    public function testAValidRepositoryNameIsReturnedAsIs(string $repository): void
    {
        self::assertSame($repository, PathSegment::repository($repository));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRepositories(): array
    {
        return [
            'empty' => [''],
            'one hundred and one characters' => [str_repeat('a', 101)],
            'current directory' => ['.'],
            'parent directory' => ['..'],
            'slash' => ['wid/get'],
            'space' => ['wid get'],
            'trailing newline' => ["widget\n"],
        ];
    }

    #[DataProvider('invalidRepositories')]
    public function testAnInvalidRepositoryNameIsRefused(string $repository): void
    {
        $refusal = self::thrownBy(static fn () => PathSegment::repository($repository));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The repository name must be 1 to 100 ASCII letters, digits, ".", "_" or "-", and cannot be "." or "..".', $refusal->getMessage());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validRefs(): array
    {
        return [
            'branch' => ['main', 'main'],
            'nested branch keeps its slashes' => ['feature/login', 'feature/login'],
            'reserved characters are encoded' => ['v1.0+build#2', 'v1.0%2Bbuild%232'],
            'non-ASCII is encoded' => ["caf\u{e9}", 'caf%C3%A9'],
            'two hundred and fifty-five bytes' => [str_repeat('a', 255), str_repeat('a', 255)],
        ];
    }

    #[DataProvider('validRefs')]
    public function testAValidRefIsEncodedSegmentBySegment(string $ref, string $encoded): void
    {
        self::assertSame($encoded, PathSegment::ref($ref));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRefs(): array
    {
        return [
            'empty' => [''],
            'two hundred and fifty-six bytes' => [str_repeat('a', 256)],
            'leading parent segment' => ['../x'],
            'inner parent segment' => ['a/../b'],
            'current segment' => ['a/./b'],
            'empty segment' => ['a//b'],
            'leading slash' => ['/main'],
            'trailing slash' => ['main/'],
            'space' => ['ma in'],
            'tab' => ["main\t"],
            'delete' => ["main\x7f"],
            'C1 control' => ["main\u{85}"],
            'no-break space' => ["main\u{a0}"],
            'invalid UTF-8' => ["main\xff"],
        ];
    }

    #[DataProvider('invalidRefs')]
    public function testAnInvalidRefIsRefused(string $ref): void
    {
        $refusal = self::thrownBy(static fn () => PathSegment::ref($ref));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The git ref must be 1 to 255 bytes of UTF-8 without whitespace or control characters, and cannot have an empty, "." or ".." segment between slashes.', $refusal->getMessage());
    }
}
