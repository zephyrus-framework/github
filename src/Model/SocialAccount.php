<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * A social account linked to a GitHub profile.
 */
final readonly class SocialAccount
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public string $provider,
        public string $url,
        private array $payload,
    ) {
    }

    /**
     * Builds a social account from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            provider: $read->string('provider'),
            url: $read->string('url'),
            payload: $payload,
        );
    }

    /**
     * Returns the payload as GitHub sent it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->payload;
    }
}
