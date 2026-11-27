<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * A user or organization embedded in another object: a repository owner, a release author, an
 * installation account or an organization list item.
 */
final readonly class Account
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public int $id,
        public string $login,
        public string $type,
        public ?string $avatarUrl,
        private array $payload,
    ) {
    }

    /**
     * Builds an account from GitHub's JSON object.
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
            type: $read->string('type'),
            avatarUrl: $read->optionalString('avatar_url'),
            payload: $payload,
        );
    }

    /**
     * Builds an organization account from a GitHub object that leaves the type out, such as an
     * organization list item or a membership's organization.
     *
     * @internal
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromOrganizationArray(array $payload): self
    {
        return self::fromArray($payload + ['type' => 'Organization']);
    }

    public function isOrganization(): bool
    {
        return $this->type === 'Organization';
    }

    /**
     * Returns the payload as GitHub sent it, except for an organization from
     * GitHubClient::getOrganizations() or an OrganizationMembership, which also carries the "type"
     * GitHub leaves out there.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->payload;
    }
}
