<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * An issue of a repository.
 */
final readonly class Issue
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public int $id,
        public int $number,
        public string $title,
        public string $state,
        public string $htmlUrl,
        private array $payload,
    ) {
    }

    /**
     * Builds an issue from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            id: $read->int('id'),
            number: $read->int('number'),
            title: $read->string('title'),
            state: $read->string('state'),
            htmlUrl: $read->string('html_url'),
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
