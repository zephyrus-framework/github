<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Http;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Http\Base64Url;

final class Base64UrlTest extends TestCase
{
    public function testTheUrlAlphabetReplacesPlusAndSlashAndThePaddingIsDropped(): void
    {
        self::assertSame('-_8', Base64Url::encode("\xfb\xff"));
    }
}
