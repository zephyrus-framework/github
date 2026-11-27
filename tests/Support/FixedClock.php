<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Support;

use Psr\Clock\ClockInterface;

/**
 * A clock that stays on the instant it is given until a test moves it.
 */
final class FixedClock implements ClockInterface
{
    private function __construct(private \DateTimeImmutable $now)
    {
    }

    public static function at(string $instant): self
    {
        return new self(new \DateTimeImmutable($instant));
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function moveTo(\DateTimeImmutable $instant): void
    {
        $this->now = $instant;
    }
}
