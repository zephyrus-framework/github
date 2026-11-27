<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Account;
use Zephyrus\GitHub\Model\Payload;

/**
 * An installation of the App on a user or organization account.
 */
final readonly class Installation
{
    /**
     * @param array<string, string> $permissions
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public int $id,
        public Account $account,
        public string $repositorySelection,
        public array $permissions,
        public ?\DateTimeImmutable $suspendedAt,
        private array $payload,
    ) {
    }

    /**
     * Builds an installation from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            id: $read->int('id'),
            account: Account::fromArray($read->object('account')),
            repositorySelection: $read->string('repository_selection'),
            permissions: Permissions::read(self::class, $read),
            suspendedAt: $read->optionalDate('suspended_at'),
            payload: $payload,
        );
    }

    public function isSuspended(): bool
    {
        return $this->suspendedAt !== null;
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
