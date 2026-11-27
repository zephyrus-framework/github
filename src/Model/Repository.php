<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * A GitHub repository.
 */
final readonly class Repository
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public int $id,
        public string $nodeId,
        public string $name,
        public string $fullName,
        public Account $owner,
        public bool $private,
        public string $visibility,
        public bool $fork,
        public bool $archived,
        public bool $disabled,
        public bool $isTemplate,
        public string $defaultBranch,
        public string $htmlUrl,
        public string $url,
        public ?string $description,
        private array $payload,
    ) {
    }

    /**
     * Builds a repository from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            id: $read->int('id'),
            nodeId: $read->string('node_id'),
            name: $read->string('name'),
            fullName: $read->string('full_name'),
            owner: Account::fromArray($read->object('owner')),
            private: $read->bool('private'),
            visibility: $read->string('visibility'),
            fork: $read->bool('fork'),
            archived: $read->bool('archived'),
            disabled: $read->bool('disabled'),
            isTemplate: $read->bool('is_template'),
            defaultBranch: $read->string('default_branch'),
            htmlUrl: $read->string('html_url'),
            url: $read->string('url'),
            description: $read->optionalString('description'),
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
