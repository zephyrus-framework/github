<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Http;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Http\SystemClock;

final class SystemClockTest extends TestCase
{
    public function testNowIsTheCurrentTimeInUtc(): void
    {
        $before = time();
        $now = new SystemClock()->now();
        $after = time();

        self::assertGreaterThanOrEqual($before, $now->getTimestamp());
        self::assertLessThanOrEqual($after, $now->getTimestamp());
        self::assertSame('UTC', $now->getTimezone()->getName());
    }
}
