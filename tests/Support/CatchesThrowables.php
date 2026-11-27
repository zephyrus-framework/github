<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Support;

use PHPUnit\Framework\Assert;

trait CatchesThrowables
{
    /**
     * Runs the action and returns what it threw, failing the test when it threw nothing.
     */
    private static function thrownBy(callable $action): \Throwable
    {
        try {
            $action();
        } catch (\Throwable $thrown) {
            return $thrown;
        }
        Assert::fail('expected a refusal');
    }
}
