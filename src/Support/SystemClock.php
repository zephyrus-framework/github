<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Support;

use Psr\Clock\ClockInterface;

/**
 * The clock used when none is injected: the current time in UTC.
 *
 * @internal
 */
final class SystemClock implements ClockInterface
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
