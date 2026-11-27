<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;

/**
 * The authenticated user's membership in an organization.
 */
final readonly class OrganizationMembership
{
    /**
     * @param string $state "active" or "pending" (invited, not yet accepted)
     * @param string $role "admin", "member" or "billing_manager"
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public string $state,
        public string $role,
        public Account $organization,
        private array $payload,
    ) {
    }

    /**
     * Builds a membership from GitHub's JSON object; its organization is an Account of type "Organization".
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            state: $read->string('state'),
            role: $read->string('role'),
            organization: Account::fromArray($read->object('organization') + ['type' => 'Organization']),
            payload: $payload,
        );
    }

    public function isActiveAdmin(): bool
    {
        return $this->state === 'active' && $this->role === 'admin';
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
