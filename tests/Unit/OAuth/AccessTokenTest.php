<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\OAuth;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\OAuth\AccessToken;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\RecordsTraceArguments;

final class AccessTokenTest extends TestCase
{
    use CatchesThrowables;
    use RecordsTraceArguments;

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2030-03-01T12:00:00Z');
    }

    public function testAnOAuthAppTokenHasNoExpiryNorRefreshToken(): void
    {
        $token = AccessToken::fromPayload(['access_token' => 'gho_a', 'token_type' => 'bearer', 'scope' => 'read:user, user:email,,'], $this->now());

        self::assertSame('gho_a', $token->token);
        self::assertSame('bearer', $token->tokenType);
        self::assertSame(['read:user', 'user:email'], $token->scopes);
        self::assertNull($token->refreshToken);
        self::assertNull($token->expiresAt);
        self::assertNull($token->refreshTokenExpiresAt);
    }

    public function testAnEmptyScopeGivesNoScopes(): void
    {
        $token = AccessToken::fromPayload(['access_token' => 'gho_a', 'scope' => ''], $this->now());

        self::assertSame([], $token->scopes);
    }

    public function testAGitHubAppTokenIsDatedFromTheClock(): void
    {
        $token = AccessToken::fromPayload([
            'access_token' => 'ghu_a',
            'refresh_token' => 'ghr_a',
            'expires_in' => 28800,
            'refresh_token_expires_in' => 15897600,
        ], $this->now());

        self::assertSame('ghr_a', $token->refreshToken);
        self::assertEquals(new \DateTimeImmutable('2030-03-01T20:00:00Z'), $token->expiresAt);
        self::assertEquals(new \DateTimeImmutable('2030-09-01T12:00:00Z'), $token->refreshTokenExpiresAt);
    }

    public function testAMistypedExpiryIsRefused(): void
    {
        $refusal = self::thrownBy(fn () => AccessToken::fromPayload(['access_token' => 'ghu_a', 'expires_in' => '28800'], $this->now()));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build AccessToken: field "expires_in" is neither null nor a non-negative integer.', $refusal->getMessage());
    }

    public function testAMissingTokenIsRefused(): void
    {
        $refusal = self::thrownBy(fn () => AccessToken::fromPayload(['access_token' => ''], $this->now()));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build AccessToken: field "access_token" is missing or is not a string.', $refusal->getMessage());
    }

    public function testARefusedPayloadKeepsItsTokensOutOfTheTraceArguments(): void
    {
        $now = $this->now();

        $refusal = self::thrownBy(static fn () => AccessToken::fromPayload(['access_token' => 'secret-access', 'refresh_token' => 'secret-refresh', 'expires_in' => 'soon'], $now));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertStringNotContainsString('secret-access', self::traceOf($refusal));
        self::assertStringNotContainsString('secret-refresh', self::traceOf($refusal));
    }

    public function testTheTokensAreMaskedWhenTheObjectIsDumped(): void
    {
        $token = AccessToken::fromPayload(['access_token' => 'secret-access', 'refresh_token' => 'secret-refresh'], $this->now());

        $dump = print_r($token, true);

        self::assertStringNotContainsString('secret-access', $dump);
        self::assertStringNotContainsString('secret-refresh', $dump);
    }

    public function testJsonEncodingMasksTheTokens(): void
    {
        $token = AccessToken::fromPayload(['access_token' => 'secret-access', 'refresh_token' => 'secret-refresh'], $this->now());

        $encoded = json_decode(json_encode($token, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('********', $encoded['token']);
        self::assertSame('********', $encoded['refreshToken']);
    }
}
