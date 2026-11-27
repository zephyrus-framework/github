<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * A GitHub user profile.
 */
final readonly class User
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public int $id,
        public string $login,
        public string $nodeId,
        public string $type,
        public string $avatarUrl,
        public string $htmlUrl,
        public ?string $name,
        public ?string $email,
        public ?string $company,
        public ?string $blog,
        public ?string $location,
        public ?string $bio,
        public ?string $twitterUsername,
        private array $payload,
    ) {
    }

    /**
     * Builds a user from GitHub's JSON object.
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
            type: $read->string('type'),
            avatarUrl: $read->string('avatar_url'),
            htmlUrl: $read->string('html_url'),
            name: $read->optionalString('name'),
            email: $read->optionalString('email'),
            company: $read->optionalString('company'),
            blog: $read->optionalString('blog'),
            location: $read->optionalString('location'),
            bio: $read->optionalString('bio'),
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
