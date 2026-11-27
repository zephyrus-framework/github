<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Webhook;

use Zephyrus\GitHub\Exception\InvalidSignatureException;

/**
 * Verifies the signature GitHub attaches to every webhook delivery.
 */
final class WebhookSignature
{
    public const string HEADER = 'X-Hub-Signature-256';

    private const string PREFIX = 'sha256=';

    private function __construct()
    {
    }

    /**
     * Checks the signature header of a delivery against its payload.
     *
     * The payload is the raw request body, byte for byte, before any JSON decoding.
     *
     * @param ?string $signatureHeader the value of the X-Hub-Signature-256 header, null when absent
     * @throws \InvalidArgumentException when the secret is empty
     * @throws InvalidSignatureException when the signature is missing, malformed or does not match
     */
    public static function verify(string $payload, ?string $signatureHeader, #[\SensitiveParameter] string $secret): void
    {
        if ($secret === '') {
            throw new \InvalidArgumentException('The webhook secret cannot be empty.');
        }
        if ($signatureHeader === null || $signatureHeader === '') {
            throw new InvalidSignatureException('The webhook delivery has no ' . self::HEADER . ' signature.');
        }
        if (preg_match('/^sha256=[0-9a-fA-F]{64}\z/', $signatureHeader) !== 1) {
            throw new InvalidSignatureException('The webhook ' . self::HEADER . ' signature is not "sha256=" followed by 64 hexadecimal digits.');
        }
        $expected = self::PREFIX . hash_hmac('sha256', $payload, $secret);
        if (!hash_equals($expected, strtolower($signatureHeader))) {
            throw new InvalidSignatureException('The webhook signature does not match the payload.');
        }
    }
}
