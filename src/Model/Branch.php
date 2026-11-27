<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * A branch of a repository and the commit it points to.
 */
final readonly class Branch
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public string $name,
        public string $commitSha,
        public bool $protected,
        private array $payload,
    ) {
    }

    /**
     * Builds a branch from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            name: $read->string('name'),
            commitSha: $read->nested('commit')->string('sha'),
            protected: $read->bool('protected'),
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
