<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\App;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\App\AppClient;
use Zephyrus\GitHub\App\AppConfiguration;
use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\Exception\UnauthorizedException;
use Zephyrus\GitHub\State;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\FakeGitHub;
use Zephyrus\GitHub\Tests\Support\FixedClock;
use Zephyrus\GitHub\Tests\Support\Keys;
use Zephyrus\GitHub\Tests\Support\Payloads;

final class AppClientTest extends TestCase
{
    use CatchesThrowables;

    private const int NOW = 1_900_000_000;
    private const string EXPIRES_AT = '2030-03-17T17:50:00Z';

    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->clock = FixedClock::at('@' . self::NOW);
    }

    public function testTheJwtIsSignedWithTheAppKeyAndBackdatedOneMinute(): void
    {
        $jwt = $this->client('1234')->createJwt();

        [$header, $payload] = self::decode($jwt);
        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT'], $header);
        self::assertSame(['iat' => self::NOW - 60, 'exp' => self::NOW + 540, 'iss' => 1234], $payload);
        self::assertTrue(self::signatureIsValid($jwt));
    }

    public function testAClientIdIsSentAsAStringIssuer(): void
    {
        $jwt = $this->client('Iv1.0123456789abcdef')->createJwt();

        self::assertSame('Iv1.0123456789abcdef', self::decode($jwt)[1]['iss']);
        self::assertTrue(self::signatureIsValid($jwt));
    }

    public function testTheJwtFollowsTheClock(): void
    {
        $client = $this->client('1234');
        $first = self::decode($client->createJwt())[1];
        $this->clock->moveTo($this->clock->now()->modify('+100 seconds'));

        self::assertSame($first['exp'] + 100, self::decode($client->createJwt())[1]['exp']);
    }

    public function testTheInstallationLinkCarriesTheSlugAndAFreshState(): void
    {
        $request = $this->client('1234', 'example-app')->createInstallationRequest();

        self::assertSame('https://github.com/apps/example-app/installations/new?state=' . $request->state, $request->url);
        State::verify($request->state, $request->state);
        self::assertNotSame($request->state, $this->client('1234', 'example-app')->createInstallationRequest()->state);
    }

    public function testAStateOfYourOwnIsKeptAndEncoded(): void
    {
        $request = $this->client('1234', 'example-app')->createInstallationRequest('a b&c');

        self::assertSame('a b&c', $request->state);
        self::assertSame('https://github.com/apps/example-app/installations/new?state=a%20b%26c', $request->url);
    }

    public function testTheInstallationLinkNeedsTheSlug(): void
    {
        $refusal = self::thrownBy(fn () => $this->client('1234')->createInstallationRequest());

        self::assertInstanceOf(ConfigurationException::class, $refusal);
        self::assertSame('The installation link needs the GitHub App slug: set the "slug" key of the App configuration.', $refusal->getMessage());
    }

    public function testAnEmptyStateIsRefused(): void
    {
        $refusal = self::thrownBy(fn () => $this->client('1234', 'example-app')->createInstallationRequest(''));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The installation state cannot be empty.', $refusal->getMessage());
    }

    public function testAnInstallationIsReadWithTheAppJwt(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installation()));

        $installation = $this->client('1234', http: $github)->getInstallation(77);

        self::assertSame(77, $installation->id);
        self::assertSame('GET', $github->request()->getMethod());
        self::assertSame('https://api.github.com/app/installations/77', (string) $github->request()->getUri());
        self::assertTrue(self::signatureIsValid(self::bearer($github->request())));
        self::assertSame('1234', (string) self::decode(self::bearer($github->request()))[1]['iss']);
    }

    public function testATokenWithoutNarrowingSendsNoBody(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201));

        $token = $this->client('1234', http: $github)->createInstallationToken(77);

        self::assertSame('ghs_exampleInstallationToken', $token->token);
        self::assertSame('POST', $github->request()->getMethod());
        self::assertSame('https://api.github.com/app/installations/77/access_tokens', (string) $github->request()->getUri());
        self::assertSame('', (string) $github->request()->getBody());
        self::assertTrue(self::signatureIsValid(self::bearer($github->request())));
    }

    public function testATokenIsNarrowedToTheGivenRepositoriesAndPermissions(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201), FakeGitHub::json(Payloads::installationToken(), 201));
        $client = $this->client('1234', http: $github);

        $client->createInstallationToken(77, ['widget'], ['contents' => 'read']);
        $client->createInstallationToken(77, [], ['issues' => 'write']);

        self::assertSame(['repositories' => ['widget'], 'permissions' => ['contents' => 'read']], $github->sentJson(0));
        self::assertSame(['permissions' => ['issues' => 'write']], $github->sentJson(1));
    }

    public function testANotFoundInstallationIsNotRetriedByDefault(): void
    {
        $github = new FakeGitHub(self::notFound(), FakeGitHub::json(Payloads::installation()));

        $refusal = self::thrownBy(fn () => $this->client('1234', http: $github)->getInstallation(77));

        self::assertInstanceOf(NotFoundException::class, $refusal);
        self::assertSame(1, $github->requestCount());
    }

    public function testAFreshInstallationIsAwaitedWhenAsked(): void
    {
        $github = new FakeGitHub(self::notFound(), self::notFound(), FakeGitHub::json(Payloads::installation()));

        $installation = $this->client('1234', http: $github)->getInstallation(77, awaitFreshInstall: true);

        self::assertSame(77, $installation->id);
        self::assertSame(3, $github->requestCount());
    }

    public function testAwaitingAFreshInstallationGivesUpAfterTwoRetries(): void
    {
        $github = new FakeGitHub(self::notFound(), self::notFound(), self::notFound(), FakeGitHub::json(Payloads::installation()));

        $refusal = self::thrownBy(fn () => $this->client('1234', http: $github)->getInstallation(77, awaitFreshInstall: true));

        self::assertInstanceOf(NotFoundException::class, $refusal);
        self::assertSame(3, $github->requestCount());
    }

    public function testAnUnauthorizedAnswerIsNotRetriedEvenWhenAwaiting(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Bad credentials'], 401), FakeGitHub::json(Payloads::installation()));

        $refusal = self::thrownBy(fn () => $this->client('1234', http: $github)->getInstallation(77, awaitFreshInstall: true));

        self::assertInstanceOf(UnauthorizedException::class, $refusal);
        self::assertSame(1, $github->requestCount());
    }

    /**
     * @return array<string, array{\Closure(AppClient): mixed}>
     */
    public static function tokenRequests(): array
    {
        return [
            'a new token' => [static fn (AppClient $client) => $client->createInstallationToken(77)],
            'the cached token' => [static fn (AppClient $client) => $client->getInstallationToken(77)],
            'an installation client' => [static fn (AppClient $client) => $client->forInstallation(77)],
        ];
    }

    /**
     * @param \Closure(AppClient): mixed $request
     */
    #[DataProvider('tokenRequests')]
    public function testATokenRequestIsNeverRetried(\Closure $request): void
    {
        $github = new FakeGitHub(self::notFound(), FakeGitHub::json(Payloads::installationToken(), 201));
        $client = $this->client('1234', http: $github);

        $refusal = self::thrownBy(static fn () => $request($client));

        self::assertInstanceOf(NotFoundException::class, $refusal);
        self::assertSame(1, $github->requestCount());
    }

    public function testANonPositiveInstallationIdIsRefusedBeforeAnyRequest(): void
    {
        $github = new FakeGitHub();
        $client = $this->client('1234', http: $github);

        foreach ([static fn () => $client->getInstallation(0), static fn () => $client->createInstallationToken(-1), static fn () => $client->getInstallationToken(0), static fn () => $client->forInstallation(0)] as $call) {
            $refusal = self::thrownBy($call);
            self::assertSame(\InvalidArgumentException::class, $refusal::class);
            self::assertSame('The installation id must be a positive integer.', $refusal->getMessage());
        }
        self::assertSame(0, $github->requestCount());
    }

    public function testAnInstallationClientActsWithTheInstallationToken(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201), FakeGitHub::json(Payloads::user()));

        $user = $this->client('1234', http: $github)->forInstallation(77)->getAuthenticatedUser();

        self::assertSame('octo-example', $user->login);
        self::assertSame('Bearer ghs_exampleInstallationToken', $github->request(1)->getHeaderLine('Authorization'));
        self::assertSame('zephyrus-framework/github', $github->request(1)->getHeaderLine('User-Agent'));
    }

    public function testTheInstallationTokenIsReusedWhileItIsFarFromExpiry(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201));
        $client = $this->client('1234', http: $github);

        $first = $client->getInstallationToken(77);
        $this->clock->moveTo(new \DateTimeImmutable(self::EXPIRES_AT)->modify('-301 seconds'));
        $second = $client->getInstallationToken(77);

        self::assertSame($first, $second);
        self::assertSame(1, $github->requestCount());
    }

    public function testTheInstallationTokenIsRenewedWithinFiveMinutesOfExpiry(): void
    {
        $github = new FakeGitHub(
            FakeGitHub::json(Payloads::installationToken(), 201),
            FakeGitHub::json(Payloads::installationToken(['token' => 'ghs_renewedToken']), 201),
        );
        $client = $this->client('1234', http: $github);

        $client->getInstallationToken(77);
        $this->clock->moveTo(new \DateTimeImmutable(self::EXPIRES_AT)->modify('-300 seconds'));

        self::assertSame('ghs_renewedToken', $client->getInstallationToken(77)->token);
    }

    public function testEachInstallationHasItsOwnToken(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201), FakeGitHub::json(Payloads::installationToken(), 201));
        $client = $this->client('1234', http: $github);

        $client->getInstallationToken(77);
        $client->getInstallationToken(78);

        self::assertSame('https://api.github.com/app/installations/78/access_tokens', (string) $github->request(1)->getUri());
    }

    public function testAnInstallationClientUsesTheCachedToken(): void
    {
        $github = new FakeGitHub(
            FakeGitHub::json(Payloads::installationToken(), 201),
            FakeGitHub::json(Payloads::user()),
            FakeGitHub::json(Payloads::installationToken(['token' => 'ghs_secondToken']), 201),
        );
        $client = $this->client('1234', http: $github);
        $this->clock->moveTo(new \DateTimeImmutable(self::EXPIRES_AT)->modify('-1 hour'));

        $client->getInstallationToken(77);
        $client->forInstallation(77)->getAuthenticatedUser();

        self::assertSame(2, $github->requestCount());
        self::assertSame('Bearer ghs_exampleInstallationToken', $github->request(1)->getHeaderLine('Authorization'));
    }

    public function testTheUserAgentIsSentOnEveryRequest(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201), FakeGitHub::json(Payloads::user()));
        $client = new AppClient(new AppConfiguration('1234', Keys::appPrivateKey()), $github->client, $this->clock, 'example-app/2.0', []);

        $client->forInstallation(77)->getAuthenticatedUser();

        self::assertSame('example-app/2.0', $github->request(0)->getHeaderLine('User-Agent'));
        self::assertSame('example-app/2.0', $github->request(1)->getHeaderLine('User-Agent'));
    }

    public function testADumpNeverShowsAnInstallationToken(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201));
        $client = $this->client('1234', http: $github);
        $client->forInstallation(77);

        $dumped = print_r($client, true);
        ob_start();
        var_dump($client);
        $dumped .= (string) ob_get_clean();

        self::assertStringNotContainsString('ghs_exampleInstallationToken', $dumped);
        self::assertStringNotContainsString('BEGIN PRIVATE KEY', $dumped);
    }

    public function testJsonEncodingMasksTheKeyAndTheCachedTokens(): void
    {
        $client = $this->client('1234', http: new FakeGitHub(FakeGitHub::json(Payloads::installationToken(), 201)));
        $client->forInstallation(77);

        $json = json_encode($client, JSON_THROW_ON_ERROR);

        self::assertSame('{"configuration":{"appId":"1234","privateKey":"********","slug":null},"tokens":{"77":"********"}}', $json);
    }

    /**
     * @param list<int> $delays
     */
    private function client(string $appId, ?string $slug = null, ?FakeGitHub $http = null, array $delays = [0, 0]): AppClient
    {
        return new AppClient(
            new AppConfiguration($appId, Keys::appPrivateKey(), $slug),
            ($http ?? new FakeGitHub())->client,
            $this->clock,
            installationRetryDelays: $delays,
        );
    }

    private static function notFound(): Response
    {
        return FakeGitHub::json(['message' => 'Not Found'], 404);
    }

    private static function bearer(\Psr\Http\Message\RequestInterface $request): string
    {
        return substr($request->getHeaderLine('Authorization'), strlen('Bearer '));
    }

    /**
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    private static function decode(string $jwt): array
    {
        [$header, $payload] = explode('.', $jwt);

        return [self::json($header), self::json($payload)];
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(string $segment): array
    {
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+\z/', $segment);

        return json_decode((string) base64_decode(strtr($segment, '-_', '+/')), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function signatureIsValid(string $jwt): bool
    {
        [$header, $payload, $signature] = explode('.', $jwt);
        $public = Keys::appPublicKey();

        return openssl_verify($header . '.' . $payload, (string) base64_decode(strtr($signature, '-_', '+/')), $public, OPENSSL_ALGO_SHA256) === 1;
    }
}
