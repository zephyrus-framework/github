<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * A release of a repository. A draft has no publication date.
 */
final readonly class Release
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public int $id,
        public string $tagName,
        public string $targetCommitish,
        public bool $draft,
        public bool $prerelease,
        public string $htmlUrl,
        public \DateTimeImmutable $createdAt,
        public ?string $name,
        public ?string $body,
        public ?\DateTimeImmutable $publishedAt,
        public ?Account $author,
        private array $payload,
    ) {
    }

    /**
     * Builds a release from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        $author = $read->optionalObject('author');
        return new self(
            id: $read->int('id'),
            tagName: $read->string('tag_name'),
            targetCommitish: $read->string('target_commitish'),
            draft: $read->bool('draft'),
            prerelease: $read->bool('prerelease'),
            htmlUrl: $read->string('html_url'),
            createdAt: $read->date('created_at'),
            name: $read->optionalString('name'),
            body: $read->optionalString('body'),
            publishedAt: $read->optionalDate('published_at'),
            author: $author === null ? null : Account::fromArray($author),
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
