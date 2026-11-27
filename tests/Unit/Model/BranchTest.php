<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Branch;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class BranchTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $branch = Branch::fromArray(Payloads::branch());

        self::assertSame('main', $branch->name);
        self::assertSame('6dcb09b5b57875f334f61aebed695e2e4193db5e', $branch->commitSha);
        self::assertTrue($branch->protected);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $branch = Branch::fromArray(Payloads::branch());

        self::assertSame(Payloads::branch(), $branch->toArray());
        self::assertEquals($branch, Branch::fromArray($branch->toArray()));
    }

    public function testACommitWithoutShaIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Branch::fromArray(Payloads::branch(['commit' => ['url' => 'https://api.github.com/x']])));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build Branch: field "commit.sha" is missing or is not a string.', $refusal->getMessage());
    }
}
