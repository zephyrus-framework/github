<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\OAuth;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Payload;

/**
 * The user access token issued by GitHub, with its optional refresh token and expiry dates.
 */
final readonly class AccessToken implements \JsonSerializable
{
    /**
     * @param list<string> $scopes
     * @param ?\DateTimeImmutable $expiresAt null when the token does not expire
     */
    public function __construct(
        #[\SensitiveParameter] public string $token,
        public string $tokenType,
        public array $scopes,
        #[\SensitiveParameter] public ?string $refreshToken,
        public ?\DateTimeImmutable $expiresAt,
        public ?\DateTimeImmutable $refreshTokenExpiresAt,
    ) {
    }

    /**
     * Builds the token from GitHub's token response, dating the expiries from $now.
     *
     * @param array<string, mixed> $values
     * @throws UnexpectedResponseException when a field is missing or mistyped
     * @internal
     */
    public static function fromPayload(#[\SensitiveParameter] array $values, \DateTimeImmutable $now): self
    {
        $payload = new Payload(self::class, $values);
        $token = $payload->string('access_token');
        if ($token === '') {
            throw new UnexpectedResponseException('Cannot build AccessToken: field "access_token" is missing or is not a string.');
        }
        $scopes = array_values(array_filter(
            array_map('trim', explode(',', $payload->optionalString('scope') ?? '')),
            static fn (string $scope): bool => $scope !== '',
        ));
        return new self(
            $token,
            $payload->optionalString('token_type') ?? 'bearer',
            $scopes,
            $payload->optionalString('refresh_token'),
            self::expiry($values, 'expires_in', $now),
            self::expiry($values, 'refresh_token_expires_in', $now),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'token' => '********',
            'tokenType' => $this->tokenType,
            'scopes' => $this->scopes,
            'refreshToken' => $this->refreshToken === null ? null : '********',
            'expiresAt' => $this->expiresAt,
            'refreshTokenExpiresAt' => $this->refreshTokenExpiresAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function expiry(#[\SensitiveParameter] array $values, string $field, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $seconds = $values[$field] ?? null;
        if ($seconds === null) {
            return null;
        }
        if (!is_int($seconds) || $seconds < 0) {
            throw new UnexpectedResponseException(sprintf('Cannot build AccessToken: field "%s" is neither null nor a non-negative integer.', $field));
        }
        return $now->add(new \DateInterval(sprintf('PT%dS', $seconds)));
    }
}
