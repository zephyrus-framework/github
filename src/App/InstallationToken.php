<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Payload;

/**
 * A short-lived token acting as an installation of the App.
 */
final readonly class InstallationToken implements \JsonSerializable
{
    /**
     * @param array<string, string> $permissions
     * @param array<string, mixed> $payload
     */
    private function __construct(
        #[\SensitiveParameter] public string $token,
        public \DateTimeImmutable $expiresAt,
        public array $permissions,
        public ?string $repositorySelection,
        private array $payload,
    ) {
    }

    /**
     * Builds an installation token from GitHub's JSON object.
     *
     * @param array<string, mixed> $payload
     * @throws UnexpectedResponseException when a required field is missing or mistyped
     */
    public static function fromArray(#[\SensitiveParameter] array $payload): self
    {
        $read = new Payload(self::class, $payload);
        return new self(
            token: $read->string('token'),
            expiresAt: $read->date('expires_at'),
            permissions: Permissions::read(self::class, $read),
            repositorySelection: $read->optionalString('repository_selection'),
            payload: $payload,
        );
    }

    /**
     * Returns the payload as GitHub sent it, token included.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'token' => '********',
            'expiresAt' => $this->expiresAt,
            'permissions' => $this->permissions,
            'repositorySelection' => $this->repositorySelection,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
}
