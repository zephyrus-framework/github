<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Exception;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\InvalidSignatureException;

final class InvalidSignatureExceptionTest extends TestCase
{
    public function testAnInvalidSignatureIsAGitHubException(): void
    {
        self::assertInstanceOf(GitHubException::class, new InvalidSignatureException('refused'));
    }
}
