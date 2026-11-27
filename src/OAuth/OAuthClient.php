<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\OAuth;

use GuzzleHttp\ClientInterface;
use Psr\Clock\ClockInterface;
use Zephyrus\GitHub\Exception\AuthorizationDeniedException;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\InvalidGrantException;
use Zephyrus\GitHub\Exception\InvalidStateException;
use Zephyrus\GitHub\Exception\OAuthException;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Http\Transport;
use Zephyrus\GitHub\State;
use Zephyrus\GitHub\Support\Base64Url;
use Zephyrus\GitHub\Support\ErrorText;
use Zephyrus\GitHub\Support\SystemClock;

/**
 * GitHub's web application OAuth flow with PKCE. It never touches the session: the application stores
 * the state and the code verifier itself.
 */
final class OAuthClient implements \JsonSerializable
{
    private const string AUTHORIZE_URL = 'https://github.com/login/oauth/authorize';
    private const array INVALID_GRANT_ERRORS = ['bad_verification_code', 'bad_refresh_token', 'invalid_grant'];

    private readonly Transport $transport;
    private readonly ClockInterface $clock;

    /**
     * @param ?ClientInterface $http the Guzzle client to send through, a client with bounded timeouts when null
     * @param ?ClockInterface $clock the time source, the system clock (UTC) when null
     * @param ?string $userAgent the User-Agent header, "zephyrus-framework/github" when null
     * @throws \InvalidArgumentException when the User-Agent cannot travel in a header
     */
    public function __construct(
        private readonly OAuthConfiguration $configuration,
        ?ClientInterface $http = null,
        ?ClockInterface $clock = null,
        ?string $userAgent = null,
    ) {
        $this->transport = new Transport($http, $userAgent);
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Builds the authorization URL with a fresh state and PKCE pair (S256).
     *
     * @param list<string> $scopes
     * @throws \InvalidArgumentException when a scope is empty or contains whitespace
     */
    public function createAuthorizationRequest(array $scopes = ['read:user', 'user:email']): AuthorizationRequest
    {
        foreach ($scopes as $scope) {
            if (preg_match('/^\S+\z/', $scope) !== 1) {
                throw new \InvalidArgumentException('An OAuth scope must be a non-empty string without whitespace.');
            }
        }
        $state = State::generate();
        $verifier = Base64Url::encode(random_bytes(32));
        $query = [
            'client_id' => $this->configuration->clientId,
            'redirect_uri' => $this->configuration->redirectUri,
        ];
        if ($scopes !== []) {
            $query['scope'] = implode(' ', $scopes);
        }
        $query += [
            'state' => $state,
            'code_challenge' => Base64Url::encode(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ];
        $url = self::AUTHORIZE_URL . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return new AuthorizationRequest($url, $state, $verifier);
    }

    /**
     * Completes the OAuth callback: checks the state, then maps an error GitHub sent back, then exchanges
     * the code for an access token.
     *
     * @param array<array-key, mixed> $query the callback's query parameters, such as $_GET
     * @throws InvalidStateException when the state is missing or does not match the expected one
     * @throws AuthorizationDeniedException when the user declined the authorization
     * @throws OAuthException when the callback carries another error, or GitHub refuses the code
     * @throws InvalidGrantException when GitHub says the code is wrong, expired or already used
     * @throws UnexpectedResponseException when the callback carries neither a code nor an error, or the
     *                                     answer carries no usable token
     * @throws \InvalidArgumentException when the code verifier is empty
     * @throws GitHubException when the request cannot be sent
     */
    public function handleCallback(
        #[\SensitiveParameter] array $query,
        string $expectedState,
        #[\SensitiveParameter] string $codeVerifier,
    ): AccessToken {
        State::verify($expectedState, self::queryString($query, 'state'));
        $error = ErrorText::clean(self::queryString($query, 'error') ?? '');
        if ($error !== '') {
            $message = self::refusalMessage('the authorization', $error, $query['error_description'] ?? null);
            throw $error === 'access_denied'
                ? new AuthorizationDeniedException($message, $error)
                : new OAuthException($message, $error);
        }
        $code = self::queryString($query, 'code');
        if ($code === null || $code === '') {
            throw new UnexpectedResponseException('The OAuth callback carries neither a code nor an error.');
        }
        return $this->exchangeCode($code, $codeVerifier);
    }

    /**
     * Exchanges the callback's authorization code for an access token.
     *
     * @throws \InvalidArgumentException when the code or the verifier is empty
     * @throws InvalidGrantException when GitHub says the code is wrong, expired or already used
     * @throws OAuthException when GitHub refuses the request otherwise
     * @throws UnexpectedResponseException when the answer carries no usable token
     * @throws GitHubException when the request cannot be sent
     */
    public function exchangeCode(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $codeVerifier): AccessToken
    {
        if ($code === '' || $codeVerifier === '') {
            throw new \InvalidArgumentException('The authorization code and the code verifier must not be empty.');
        }
        return $this->requestToken([
            'client_id' => $this->configuration->clientId,
            'client_secret' => $this->configuration->clientSecret,
            'code' => $code,
            'redirect_uri' => $this->configuration->redirectUri,
            'code_verifier' => $codeVerifier,
        ]);
    }

    /**
     * Trades a refresh token for a new access token (GitHub App user tokens only).
     *
     * @throws \InvalidArgumentException when the refresh token is empty
     * @throws InvalidGrantException when GitHub says the refresh token is wrong or expired
     * @throws OAuthException when GitHub refuses the request otherwise
     * @throws UnexpectedResponseException when the answer carries no usable token
     * @throws GitHubException when the request cannot be sent
     */
    public function refreshAccessToken(#[\SensitiveParameter] string $refreshToken): AccessToken
    {
        if ($refreshToken === '') {
            throw new \InvalidArgumentException('The refresh token must not be empty.');
        }
        return $this->requestToken([
            'client_id' => $this->configuration->clientId,
            'client_secret' => $this->configuration->clientSecret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['configuration' => $this->configuration];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /**
     * @param array<string, string> $fields
     */
    private function requestToken(#[\SensitiveParameter] array $fields): AccessToken
    {
        $answer = $this->transport->postTokenForm($fields);
        $body = $answer['body'];
        $status = $answer['status'];

        if (isset($body['error']) && is_string($body['error']) && $body['error'] !== '') {
            throw $this->refusal($body['error'], $body['error_description'] ?? null);
        }
        if ($status < 200 || $status > 299) {
            throw new OAuthException(
                sprintf('GitHub refused the OAuth token request with status %d.', $status),
                'http_' . $status,
            );
        }
        if (!isset($body['access_token'])) {
            throw new UnexpectedResponseException('GitHub answered the OAuth token request without an access token.');
        }
        return AccessToken::fromPayload($body, $this->clock->now());
    }

    private function refusal(string $error, mixed $description): OAuthException
    {
        $error = ErrorText::clean($error);
        $message = self::refusalMessage('the OAuth token request', $error, $description);
        return in_array($error, self::INVALID_GRANT_ERRORS, true)
            ? new InvalidGrantException($message, $error)
            : new OAuthException($message, $error);
    }

    private static function refusalMessage(string $subject, string $error, mixed $description): string
    {
        $text = is_string($description) ? ErrorText::clean($description) : '';
        return $text === ''
            ? sprintf('GitHub refused %s: %s.', $subject, $error)
            : sprintf('GitHub refused %s: %s (%s).', $subject, $error, $text);
    }

    /**
     * Returns a query parameter when it is a string; an array (from "?code[]=x") counts as missing.
     *
     * @param array<array-key, mixed> $query
     */
    private static function queryString(#[\SensitiveParameter] array $query, string $key): ?string
    {
        $value = $query[$key] ?? null;
        return is_string($value) ? $value : null;
    }
}
