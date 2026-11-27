<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Webhook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\InvalidSignatureException;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Webhook\WebhookSignature;

final class WebhookSignatureTest extends TestCase
{
    use CatchesThrowables;

    private const string SECRET = 'example-webhook-secret';
    private const string PAYLOAD = '{"action":"created","installation":{"id":42}}';

    public function testTheHeaderNameIsTheSha256One(): void
    {
        self::assertSame('X-Hub-Signature-256', WebhookSignature::HEADER);
    }

    public function testAMatchingSignatureIsAccepted(): void
    {
        WebhookSignature::verify(self::PAYLOAD, self::sign(self::PAYLOAD), self::SECRET);

        $this->addToAssertionCount(1);
    }

    public function testAnUpperCaseHexSignatureIsAccepted(): void
    {
        WebhookSignature::verify(self::PAYLOAD, 'sha256=' . strtoupper(hash_hmac('sha256', self::PAYLOAD, self::SECRET)), self::SECRET);

        $this->addToAssertionCount(1);
    }

    public function testAKnownVectorIsAccepted(): void
    {
        // HMAC-SHA256 vector from the GitHub webhook documentation.
        WebhookSignature::verify(
            'Hello, World!',
            'sha256=757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17',
            "It's a Secret to Everybody"
        );

        $this->addToAssertionCount(1);
    }

    public function testAnEmptySecretIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => WebhookSignature::verify(self::PAYLOAD, self::sign(self::PAYLOAD), ''));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The webhook secret cannot be empty.', $refusal->getMessage());
    }

    #[DataProvider('absentHeaders')]
    public function testAMissingSignatureIsRefused(?string $header): void
    {
        $refusal = self::thrownBy(static fn () => WebhookSignature::verify(self::PAYLOAD, $header, self::SECRET));

        self::assertInstanceOf(InvalidSignatureException::class, $refusal);
        self::assertSame('The webhook delivery has no X-Hub-Signature-256 signature.', $refusal->getMessage());
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function absentHeaders(): array
    {
        return ['null' => [null], 'empty' => ['']];
    }

    #[DataProvider('malformedHeaders')]
    public function testAMalformedSignatureIsRefused(string $header): void
    {
        $refusal = self::thrownBy(static fn () => WebhookSignature::verify(self::PAYLOAD, $header, self::SECRET));

        self::assertInstanceOf(InvalidSignatureException::class, $refusal);
        self::assertSame('The webhook X-Hub-Signature-256 signature is not "sha256=" followed by 64 hexadecimal digits.', $refusal->getMessage());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedHeaders(): array
    {
        $hex = hash_hmac('sha256', self::PAYLOAD, self::SECRET);

        return [
            'no prefix' => [$hex],
            'sha1 prefix' => ['sha1=' . $hex],
            'too short' => ['sha256=' . substr($hex, 1)],
            'too long' => ['sha256=' . $hex . '0'],
            'not hexadecimal' => ['sha256=' . str_repeat('z', 64)],
            'trailing newline' => ['sha256=' . $hex . "\n"],
        ];
    }

    public function testASignatureOfAnotherPayloadIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => WebhookSignature::verify(self::PAYLOAD . ' ', self::sign(self::PAYLOAD), self::SECRET));

        self::assertInstanceOf(InvalidSignatureException::class, $refusal);
        self::assertSame('The webhook signature does not match the payload.', $refusal->getMessage());
    }

    public function testASignatureMadeWithAnotherSecretIsRefused(): void
    {
        $header = 'sha256=' . hash_hmac('sha256', self::PAYLOAD, 'another-secret');

        $refusal = self::thrownBy(static fn () => WebhookSignature::verify(self::PAYLOAD, $header, self::SECRET));

        self::assertInstanceOf(InvalidSignatureException::class, $refusal);
        self::assertSame('The webhook signature does not match the payload.', $refusal->getMessage());
    }

    private static function sign(string $payload): string
    {
        return 'sha256=' . hash_hmac('sha256', $payload, self::SECRET);
    }
}
