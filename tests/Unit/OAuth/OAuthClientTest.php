<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\OAuth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\InvalidGrantException;
use Zephyrus\GitHub\Exception\OAuthException;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\OAuth\OAuthClient;
use Zephyrus\GitHub\OAuth\OAuthConfiguration;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\FakeGitHub;
use Zephyrus\GitHub\Tests\Support\RecordsTraceArguments;

final class OAuthClientTest extends TestCase
{
    use CatchesThrowables;
    use RecordsTraceArguments;

    private const string SECRET = 'client-secret-value';
    private const string CODE = 'callback-code-value';
    private const string VERIFIER = 'stored-verifier-value-0123456789abcdefghijk';
    private const string REFRESH = 'ghr_refreshValue';
    private const string REDIRECT = 'https://app.example.com/github/callback?from=login';

    private function client(?FakeGitHub $github = null): OAuthClient
    {
        $clock = new class implements ClockInterface {
            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2030-03-01T12:00:00Z');
            }
        };
        return new OAuthClient(
            new OAuthConfiguration('Iv1.example', self::SECRET, self::REDIRECT),
            ($github ?? new FakeGitHub())->client,
            $clock,
        );
    }

    /**
     * @return array<string, string>
     */
    private static function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        /** @var array<string, string> $query */
        return $query;
    }

    /**
     * @return array<string, string>
     */
    private static function form(FakeGitHub $github, int $index = 0): array
    {
        parse_str((string) $github->request($index)->getBody(), $form);
        /** @var array<string, string> $form */
        return $form;
    }

    public function testTheAuthorizationUrlCarriesEveryParameter(): void
    {
        $request = $this->client()->createAuthorizationRequest();

        self::assertSame('https://github.com/login/oauth/authorize', explode('?', $request->url)[0]);
        $query = self::query($request->url);
        self::assertSame('Iv1.example', $query['client_id']);
        self::assertSame(self::REDIRECT, $query['redirect_uri']);
        self::assertSame('read:user user:email', $query['scope']);
        self::assertSame($request->state, $query['state']);
        self::assertSame('S256', $query['code_challenge_method']);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $request->codeVerifier, true)), '+/', '-_'), '=');
        self::assertSame($challenge, $query['code_challenge']);
        self::assertCount(6, $query);
    }

    public function testTheUrlIsEncodedAsRfc3986(): void
    {
        $request = $this->client()->createAuthorizationRequest(['repo']);

        self::assertStringContainsString('redirect_uri=https%3A%2F%2Fapp.example.com%2Fgithub%2Fcallback%3Ffrom%3Dlogin', $request->url);
        self::assertStringNotContainsString('+', $request->url);
    }

    public function testTheVerifierIs43UnpaddedBase64UrlCharactersAndEveryRequestIsFresh(): void
    {
        $client = $this->client();

        $first = $client->createAuthorizationRequest();
        $second = $client->createAuthorizationRequest();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}\z/', $first->codeVerifier);
        self::assertNotSame($first->codeVerifier, $second->codeVerifier);
        self::assertNotSame($first->state, $second->state);
    }

    public function testAnEmptyScopeListOmitsTheScopeParameter(): void
    {
        $query = self::query($this->client()->createAuthorizationRequest([])->url);

        self::assertArrayNotHasKey('scope', $query);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function invalidScopes(): array
    {
        return [
            'empty' => [['']],
            'whitespace inside' => [['read user']],
            'newline' => [["repo\n"]],
        ];
    }

    /**
     * @param list<string> $scopes
     */
    #[DataProvider('invalidScopes')]
    public function testAnInvalidScopeIsRefused(array $scopes): void
    {
        $refusal = self::thrownBy(fn () => $this->client()->createAuthorizationRequest($scopes));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('An OAuth scope must be a non-empty string without whitespace.', $refusal->getMessage());
    }

    public function testTheCodeIsExchangedThroughAFormPostToTheTokenEndpoint(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['access_token' => 'gho_a', 'token_type' => 'bearer', 'scope' => 'read:user']));

        $token = $this->client($github)->exchangeCode(self::CODE, self::VERIFIER);

        $request = $github->request();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://github.com/login/oauth/access_token', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('zephyrus-framework/github', $request->getHeaderLine('User-Agent'));
        self::assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        self::assertSame([
            'client_id' => 'Iv1.example',
            'client_secret' => self::SECRET,
            'code' => self::CODE,
            'redirect_uri' => self::REDIRECT,
            'code_verifier' => self::VERIFIER,
        ], self::form($github));
        self::assertSame('gho_a', $token->token);
        self::assertSame(['read:user'], $token->scopes);
    }

    public function testTheExpiriesAreDatedFromTheClock(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([
            'access_token' => 'ghu_a', 'refresh_token' => self::REFRESH, 'expires_in' => 3600, 'refresh_token_expires_in' => 7200,
        ]));

        $token = $this->client($github)->exchangeCode(self::CODE, self::VERIFIER);

        self::assertEquals(new \DateTimeImmutable('2030-03-01T13:00:00Z'), $token->expiresAt);
        self::assertEquals(new \DateTimeImmutable('2030-03-01T14:00:00Z'), $token->refreshTokenExpiresAt);
    }

    public function testARefreshSendsTheRefreshGrant(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['access_token' => 'ghu_b', 'refresh_token' => 'ghr_b', 'expires_in' => 60]));

        $token = $this->client($github)->refreshAccessToken(self::REFRESH);

        self::assertSame('POST', $github->request()->getMethod());
        self::assertSame('https://github.com/login/oauth/access_token', (string) $github->request()->getUri());
        self::assertSame('application/json', $github->request()->getHeaderLine('Accept'));
        self::assertSame([
            'client_id' => 'Iv1.example',
            'client_secret' => self::SECRET,
            'grant_type' => 'refresh_token',
            'refresh_token' => self::REFRESH,
        ], self::form($github));
        self::assertSame('ghr_b', $token->refreshToken);
    }

    public function testNothingIsSentWithAnEmptyCodeVerifierOrRefreshToken(): void
    {
        $github = new FakeGitHub();
        $client = $this->client($github);

        $emptyCode = self::thrownBy(static fn () => $client->exchangeCode('', self::VERIFIER));
        $emptyVerifier = self::thrownBy(static fn () => $client->exchangeCode(self::CODE, ''));
        $emptyRefresh = self::thrownBy(static fn () => $client->refreshAccessToken(''));

        self::assertSame('The authorization code and the code verifier must not be empty.', $emptyCode->getMessage());
        self::assertSame('The authorization code and the code verifier must not be empty.', $emptyVerifier->getMessage());
        self::assertSame('The refresh token must not be empty.', $emptyRefresh->getMessage());
        self::assertSame(0, $github->requestCount());
    }

    /**
     * @return array<string, array{string, string, class-string<OAuthException>, string}>
     */
    public static function refusedGrants(): array
    {
        $prefix = 'GitHub refused the OAuth token request: ';
        return [
            'expired code' => ['bad_verification_code', 'The code passed is incorrect or expired.', InvalidGrantException::class, $prefix . 'bad_verification_code (The code passed is incorrect or expired.).'],
            'bad refresh token' => ['bad_refresh_token', 'The refresh token passed is incorrect or expired.', InvalidGrantException::class, $prefix . 'bad_refresh_token (The refresh token passed is incorrect or expired.).'],
            'invalid grant' => ['invalid_grant', '', InvalidGrantException::class, $prefix . 'invalid_grant.'],
            'bad credentials' => ['incorrect_client_credentials', 'The client_id and/or client_secret passed are incorrect.', OAuthException::class, $prefix . 'incorrect_client_credentials (The client_id and/or client_secret passed are incorrect.).'],
            'redirect mismatch' => ['redirect_uri_mismatch', "The redirect_uri\nis not valid", OAuthException::class, $prefix . 'redirect_uri_mismatch (The redirect_uri is not valid).'],
            'long description' => ['redirect_uri_mismatch', str_repeat('a', 5000), OAuthException::class, $prefix . 'redirect_uri_mismatch (' . str_repeat('a', 200) . ').'],
        ];
    }

    /**
     * @param class-string<OAuthException> $class
     */
    #[DataProvider('refusedGrants')]
    public function testAnErrorAnsweredWithStatus200IsMappedToItsClassAndMessage(string $error, string $description, string $class, string $message): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['error' => $error, 'error_description' => $description, 'error_uri' => 'https://docs.github.com/x']));

        $refusal = self::thrownBy(fn () => $this->client($github)->exchangeCode(self::CODE, self::VERIFIER));

        self::assertSame($class, $refusal::class);
        self::assertSame($message, $refusal->getMessage());
        self::assertInstanceOf(OAuthException::class, $refusal);
        self::assertSame($error, $refusal->getError());
    }

    public function testARefreshRefusalIsMappedLikeAnExchangeRefusal(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['error' => 'bad_refresh_token', 'error_description' => 'Expired.']));

        $refusal = self::thrownBy(fn () => $this->client($github)->refreshAccessToken(self::REFRESH));

        self::assertSame(InvalidGrantException::class, $refusal::class);
        self::assertSame('GitHub refused the OAuth token request: bad_refresh_token (Expired.).', $refusal->getMessage());
    }

    public function testANon2xxStatusIsRefusedWithTheStatus(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Server Error'], 502));

        $refusal = self::thrownBy(fn () => $this->client($github)->exchangeCode(self::CODE, self::VERIFIER));

        self::assertSame(OAuthException::class, $refusal::class);
        self::assertSame('GitHub refused the OAuth token request with status 502.', $refusal->getMessage());
        self::assertInstanceOf(OAuthException::class, $refusal);
        self::assertSame('http_502', $refusal->getError());
    }

    public function testARedirectAnswerIsRefusedAndNotFollowed(): void
    {
        $github = new FakeGitHub(new \GuzzleHttp\Psr7\Response(302, ['Location' => 'https://evil.example.com/']));

        $refusal = self::thrownBy(fn () => $this->client($github)->exchangeCode(self::CODE, self::VERIFIER));

        self::assertSame('GitHub refused the OAuth token request with status 302.', $refusal->getMessage());
        self::assertSame(1, $github->requestCount());
    }

    /**
     * @return array<string, array{\GuzzleHttp\Psr7\Response}>
     */
    public static function tokenlessAnswers(): array
    {
        return [
            'object without access_token' => [FakeGitHub::json(['token_type' => 'bearer'])],
            'not JSON' => [new \GuzzleHttp\Psr7\Response(200, [], 'Not JSON')],
            'a JSON list' => [FakeGitHub::json(['a', 'b'])],
        ];
    }

    #[DataProvider('tokenlessAnswers')]
    public function testAnAnswerWithoutAnAccessTokenIsUnexpected(\GuzzleHttp\Psr7\Response $answer): void
    {
        $refusal = self::thrownBy(fn () => $this->client(new FakeGitHub($answer))->exchangeCode(self::CODE, self::VERIFIER));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('GitHub answered the OAuth token request without an access token.', $refusal->getMessage());
    }

    public function testATransportFailureNamesNeitherTheSecretNorTheForm(): void
    {
        $github = new FakeGitHub(FakeGitHub::connectionFailure());

        $refusal = self::thrownBy(fn () => $this->client($github)->exchangeCode(self::CODE, self::VERIFIER));

        self::assertSame(GitHubException::class, $refusal::class);
        self::assertSame('GitHub API request POST /login/oauth/access_token failed (ConnectException): cURL error 28: Operation timed out after 15000 milliseconds for https://github.com/login/oauth/access_token.', $refusal->getMessage());
    }

    public function testATokenEndpointFailureChainsNothingAndKeepsEverySecretOutOfItsTraceArguments(): void
    {
        $client = $this->client(new FakeGitHub(FakeGitHub::connectionFailure()));

        // Caught here, not in a closure: a closure argument would put the fake's recorded form in the trace.
        try {
            $client->exchangeCode(self::CODE, self::VERIFIER);
        } catch (GitHubException $refusal) {
            self::assertNull($refusal->getPrevious());
            foreach ([self::SECRET, self::CODE, self::VERIFIER] as $secret) {
                self::assertStringNotContainsString($secret, self::traceOf($refusal));
            }
            return;
        }
        self::fail('expected a refusal');
    }

    public function testNoRefusalMessageEverContainsASecret(): void
    {
        $answers = [
            FakeGitHub::json(['error' => 'bad_verification_code', 'error_description' => 'The code passed is incorrect or expired.']),
            FakeGitHub::json(['message' => 'boom'], 500),
            FakeGitHub::json([]),
            FakeGitHub::connectionFailure(),
        ];
        foreach ($answers as $answer) {
            $client = $this->client(new FakeGitHub($answer));

            $refusal = self::thrownBy(static fn () => $client->exchangeCode(self::CODE, self::VERIFIER));

            foreach ([self::SECRET, self::CODE, self::VERIFIER] as $secret) {
                self::assertStringNotContainsString($secret, (string) $refusal);
            }
        }
    }

    public function testJsonEncodingMasksTheClientSecret(): void
    {
        $json = json_encode($this->client(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        self::assertSame('{"configuration":{"clientId":"Iv1.example","clientSecret":"********","redirectUri":"' . self::REDIRECT . '"}}', $json);
    }
}
