<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Exception;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\InvalidGrantException;
use Zephyrus\GitHub\Exception\OAuthException;

final class OAuthExceptionTest extends TestCase
{
    public function testItCarriesGitHubsErrorCode(): void
    {
        $exception = new OAuthException('refused', 'incorrect_client_credentials');

        self::assertSame('incorrect_client_credentials', $exception->getError());
        self::assertInstanceOf(GitHubException::class, $exception);
    }

    public function testAnInvalidGrantIsAnOAuthException(): void
    {
        $exception = new InvalidGrantException('refused', 'bad_refresh_token');

        self::assertInstanceOf(OAuthException::class, $exception);
        self::assertSame('bad_refresh_token', $exception->getError());
    }
}
