<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\OAuth;

use GuzzleHttp\ClientInterface;
use Psr\Clock\ClockInterface;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\InvalidGrantException;
use Zephyrus\GitHub\Exception\OAuthException;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Http\SystemClock;
use Zephyrus\GitHub\Http\Transport;
use Zephyrus\GitHub\State;

/**
 * GitHub's web application OAuth flow with PKCE. It never touches the session: the application stores
 * the state and the code verifier itself.
 *
 * Example:
 *
 *     $oauth = new OAuthClient(OAuthConfiguration::fromArray($config['github']));
 *     $request = $oauth->createAuthorizationRequest();
 *     // store $request->state and $request->codeVerifier in the session, then redirect to $request->url
 *     // on the callback:
 *     State::verify($storedState, $_GET['state'] ?? null);
 *     $token = $oauth->exchangeCode($_GET['code'], $storedVerifier);
 */
final class OAuthClient implements \JsonSerializable
{
    private const string AUTHORIZE_URL = 'https://github.com/login/oauth/authorize';
    private const array INVALID_GRANT_ERRORS = ['bad_verification_code', 'bad_refresh_token', 'invalid_grant'];
    private const int ERROR_TEXT_LIMIT = 200;

    private readonly Transport $transport;
    private readonly ClockInterface $clock;

    public function __construct(
        private readonly OAuthConfiguration $configuration,
        ?ClientInterface $http = null,
        ?ClockInterface $clock = null,
        string $userAgent = Transport::DEFAULT_USER_AGENT,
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
        $verifier = self::base64Url(random_bytes(32));
        $query = [
            'client_id' => $this->configuration->clientId,
            'redirect_uri' => $this->configuration->redirectUri,
        ];
        if ($scopes !== []) {
            $query['scope'] = implode(' ', $scopes);
        }
        $query += [
            'state' => $state,
            'code_challenge' => self::base64Url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ];
        $url = self::AUTHORIZE_URL . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return new AuthorizationRequest($url, $state, $verifier);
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
        $error = self::clean($error);
        $text = is_string($description) ? self::clean($description) : '';
        $message = $text === ''
            ? sprintf('GitHub refused the OAuth token request: %s.', $error)
            : sprintf('GitHub refused the OAuth token request: %s (%s).', $error, $text);
        return in_array($error, self::INVALID_GRANT_ERRORS, true)
            ? new InvalidGrantException($message, $error)
            : new OAuthException($message, $error);
    }

    private static function clean(string $text): string
    {
        $text = trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $text) ?? '');
        return mb_strimwidth($text, 0, self::ERROR_TEXT_LIMIT, '', 'UTF-8');
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
