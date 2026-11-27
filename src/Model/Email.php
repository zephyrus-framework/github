<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * An email address of the authenticated user.
 */
final readonly class Email
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public string $email,
        public bool $primary,
        public bool $verified,
        public ?string $visibility,
        private array $payload,
    ) {
    }

    /**
     * Builds an email from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            email: $read->string('email'),
            primary: $read->bool('primary'),
            verified: $read->bool('verified'),
            visibility: $read->optionalString('visibility'),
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
