<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * A GitHub organization profile.
 */
final readonly class Organization
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public int $id,
        public string $login,
        public string $nodeId,
        public string $avatarUrl,
        public string $htmlUrl,
        public bool $isVerified,
        public ?string $name,
        public ?string $description,
        public ?string $email,
        public ?string $company,
        public ?string $blog,
        public ?string $location,
        public ?string $twitterUsername,
        private array $payload,
    ) {
    }

    /**
     * Builds an organization from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            id: $read->int('id'),
            login: $read->string('login'),
            nodeId: $read->string('node_id'),
            avatarUrl: $read->string('avatar_url'),
            htmlUrl: $read->string('html_url'),
            isVerified: $read->optionalBool('is_verified') ?? false,
            name: $read->optionalString('name'),
            description: $read->optionalString('description'),
            email: $read->optionalString('email'),
            company: $read->optionalString('company'),
            blog: $read->optionalString('blog'),
            location: $read->optionalString('location'),
            twitterUsername: $read->optionalString('twitter_username'),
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
