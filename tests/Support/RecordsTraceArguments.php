<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

/**
 * Keeps the arguments of every stack frame, as PHP does when no php.ini turns them off.
 */
trait RecordsTraceArguments
{
    private string|false $previousIgnoreArgs = false;

    #[Before]
    protected function recordTraceArguments(): void
    {
        $this->previousIgnoreArgs = ini_set('zend.exception_ignore_args', '0');
    }

    #[After]
    protected function restoreTraceArguments(): void
    {
        if ($this->previousIgnoreArgs !== false) {
            ini_set('zend.exception_ignore_args', $this->previousIgnoreArgs);
        }
    }

    private static function traceOf(\Throwable $thrown): string
    {
        return print_r($thrown->getTrace(), true);
    }
}
