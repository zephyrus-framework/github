<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Issue;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class IssueTest extends TestCase
{
    use CatchesThrowables;

    public function testAPayloadMapsToItsProperties(): void
    {
        $issue = Issue::fromArray(Payloads::issue());

        self::assertSame(5001, $issue->id);
        self::assertSame(42, $issue->number);
        self::assertSame('Broken build', $issue->title);
        self::assertSame('open', $issue->state);
        self::assertSame('https://github.com/acme/widget/issues/42', $issue->htmlUrl);
    }

    public function testItRoundTripsThroughToArray(): void
    {
        $issue = Issue::fromArray(Payloads::issue());

        self::assertSame(Payloads::issue(), $issue->toArray());
        self::assertEquals($issue, Issue::fromArray($issue->toArray()));
    }

    public function testAMissingRequiredFieldIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => Issue::fromArray(Payloads::without(Payloads::issue(), 'number')));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build Issue: field "number" is missing or is not an integer.', $refusal->getMessage());
    }
}
