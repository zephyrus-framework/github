<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Http;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\ApiException;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\Exception\UnauthorizedException;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Http\Transport;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\FakeGitHub;
use Zephyrus\GitHub\Tests\Support\RecordsTraceArguments;

final class TransportTest extends TestCase
{
    use CatchesThrowables;
    use RecordsTraceArguments;

    private const string TOKEN = 'ghu_exampleToken123';

    public function testEveryApiCallCarriesTheGitHubHeadersAndTheBearerToken(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['login' => 'octo']));

        new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN);

        $request = $github->request();
        self::assertSame('https://api.github.com/user', (string) $request->getUri());
        self::assertSame('application/vnd.github+json', $request->getHeaderLine('Accept'));
        self::assertSame('2022-11-28', $request->getHeaderLine('X-GitHub-Api-Version'));
        self::assertSame('zephyrus-framework/github', $request->getHeaderLine('User-Agent'));
        self::assertSame('Bearer ' . self::TOKEN, $request->getHeaderLine('Authorization'));
    }

    public function testACallWithoutTokenSendsNoAuthorization(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['login' => 'octo']));

        new Transport($github->client)->fetchObject('GET', '/users/octo', null);

        self::assertFalse($github->request()->hasHeader('Authorization'));
    }

    public function testTheUserAgentCanBeOverridden(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([]));

        new Transport($github->client, 'example-app/2.0')->fetchObject('GET', '/user', self::TOKEN);

        self::assertSame('example-app/2.0', $github->request()->getHeaderLine('User-Agent'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidUserAgents(): array
    {
        return [
            'empty' => [''],
            'blank' => ['   '],
            'header injection' => ["example-app\r\nX-Injected: 1"],
        ];
    }

    #[DataProvider('invalidUserAgents')]
    public function testAnUnusableUserAgentIsRefused(string $userAgent): void
    {
        $refusal = self::thrownBy(static fn () => new Transport(new FakeGitHub()->client, $userAgent));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The User-Agent must be a non-empty string without control characters.', $refusal->getMessage());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTokens(): array
    {
        return [
            'empty' => [''],
            'trailing newline' => ["ghu_exampleToken123\n"],
            'inner space' => ['ghu_example Token'],
            'non-ASCII' => ["ghu_\u{e9}xample"],
        ];
    }

    #[DataProvider('invalidTokens')]
    public function testATokenThatCannotTravelInAHeaderIsRefusedBeforeAnyRequest(string $token): void
    {
        $github = new FakeGitHub(FakeGitHub::json([]));

        $refusal = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', $token));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('A GitHub token must be a non-empty string of visible ASCII characters.', $refusal->getMessage());
        self::assertSame(0, $github->requestCount());
    }

    public function testAPathWithoutLeadingSlashIsRefusedBeforeAnyRequest(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([]));

        $refusal = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '.example.com/user', self::TOKEN));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('An API path must start with "/".', $refusal->getMessage());
        self::assertSame(0, $github->requestCount());
    }

    public function testTheQueryAndTheJsonBodyAreSent(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['number' => 7], 201));

        $body = new Transport($github->client)->fetchObject('POST', '/repos/acme/widget/issues', self::TOKEN, ['dry' => 'no'], ['title' => 'Broken build']);

        self::assertSame(['number' => 7], $body);
        self::assertSame('POST', $github->request()->getMethod());
        self::assertSame('dry=no', $github->request()->getUri()->getQuery());
        self::assertSame(['title' => 'Broken build'], $github->sentJson());
    }

    public function testBooleansInTheQueryAreSentAsTrueAndFalse(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([]));

        new Transport($github->client)->fetchJson('GET', '/repos/acme/widget/pulls', self::TOKEN, ['draft' => true, 'locked' => false, 'page' => 2]);

        self::assertSame('draft=true&locked=false&page=2', $github->request()->getUri()->getQuery());
    }

    public function testA404BecomesANotFoundExceptionNamingTheMethodPathAndGitHubMessage(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Not Found', 'documentation_url' => 'https://docs.github.com/rest'], 404));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/repos/acme/widget', self::TOKEN, ['ref' => 'main']));

        self::assertSame(NotFoundException::class, $failure::class);
        self::assertSame('GitHub API request GET /repos/acme/widget failed with status 404: Not Found.', $failure->getMessage());
        self::assertSame(404, $failure->getStatusCode());
    }

    public function testA401BecomesAnUnauthorizedException(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Bad credentials'], 401));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame(UnauthorizedException::class, $failure::class);
        self::assertSame('GitHub API request GET /user failed with status 401: Bad credentials.', $failure->getMessage());
    }

    public function testA422KeepsGitHubsErrors(): void
    {
        $errors = [['resource' => 'Label', 'code' => 'invalid', 'field' => 'color'], 'Description is too long'];
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Validation Failed', 'errors' => $errors], 422));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('POST', '/repos/acme/widget/labels', self::TOKEN, json: ['name' => 'bug']));

        self::assertSame(ApiException::class, $failure::class);
        self::assertSame(422, $failure->getStatusCode());
        self::assertSame([$errors[0], ['message' => 'Description is too long']], $failure->getErrors());
    }

    /**
     * @return array<string, array{int, class-string<ApiException>}>
     */
    public static function refusals(): array
    {
        return [
            'refusal' => [403, ApiException::class],
            'not found' => [404, NotFoundException::class],
        ];
    }

    #[DataProvider('refusals')]
    public function testARefusalKeepsTheTokenOutOfItsTraceArguments(int $status, string $class): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Refused'], $status));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame($class, $failure::class);
        self::assertStringNotContainsString(self::TOKEN, self::traceOf($failure));
        self::assertNull($failure->getPrevious());
    }

    public function testAnErrorWithoutJsonMessageSaysSoAndQuotesNothingOfTheBody(): void
    {
        $github = new FakeGitHub(new Response(502, [], '<html>upstream secret-looking page</html>'));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame(ApiException::class, $failure::class);
        self::assertSame('GitHub API request GET /user failed with status 502: no message.', $failure->getMessage());
        self::assertSame([], $failure->getErrors());
    }

    public function testGitHubsMessageIsFlattenedToOneLine(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => "Must have admin rights.\nForged: entry."], 403));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame('GitHub API request GET /user failed with status 403: Must have admin rights. Forged: entry.', $failure->getMessage());
    }

    public function testGitHubsMessageIsCutAt200Characters(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => str_repeat('a', 5000)], 403));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame('GitHub API request GET /user failed with status 403: ' . str_repeat('a', 200) . '.', $failure->getMessage());
    }

    public function testAnErrorThrownByAnInjectedClientIsMappedLikeAnAnswer(): void
    {
        $request = new Request('GET', 'https://api.github.com/user');
        $github = new FakeGitHub(new ClientException('Client error: body summary', $request, FakeGitHub::json(['message' => 'Not Found'], 404)));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame(NotFoundException::class, $failure::class);
        self::assertSame('GitHub API request GET /user failed with status 404: Not Found.', $failure->getMessage());
    }

    public function testATransportFailureNamesTheGuzzleExceptionAndItsReasonWithoutTheQuery(): void
    {
        $github = new FakeGitHub(FakeGitHub::connectionFailure());

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchList('/user/repos', self::TOKEN));

        self::assertSame(GitHubException::class, $failure::class);
        self::assertSame(
            'GitHub API request GET /user/repos failed (ConnectException): cURL error 28: Operation timed out after 15000 milliseconds for https://api.github.com/user/repos.',
            $failure->getMessage()
        );
    }

    public function testATransportFailureChainsNothingAndKeepsTheTokenOutOfItsTraceArguments(): void
    {
        $github = new FakeGitHub(FakeGitHub::connectionFailure());

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertNull($failure->getPrevious());
        self::assertStringNotContainsString(self::TOKEN, self::traceOf($failure));
    }

    public function testAnExceptionThrownByACustomHandlerPropagatesUnchanged(): void
    {
        $handlerFailure = new \LogicException('thrown by a custom handler');
        $github = new FakeGitHub(static fn () => throw $handlerFailure);

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame($handlerFailure, $failure);
    }

    public function testInvalidJsonIsAnUnexpectedResponseThatChainsNothing(): void
    {
        $body = '{"token":"ghs_exampleInstallationToken","expires_at":';
        $github = new FakeGitHub(new Response(201, [], $body));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('POST', '/app/installations/77/access_tokens', self::TOKEN));

        self::assertSame(UnexpectedResponseException::class, $failure::class);
        self::assertSame('GitHub API request POST /app/installations/77/access_tokens returned invalid JSON: ' . self::jsonError($body) . '.', $failure->getMessage());
        self::assertNull($failure->getPrevious());
    }

    public function testAListWhereAnObjectIsExpectedIsAnUnexpectedResponse(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([['login' => 'octo']]));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchObject('GET', '/user', self::TOKEN));

        self::assertSame(UnexpectedResponseException::class, $failure::class);
    }

    public function testANonSuccessStatusBelow400IsAnUnexpectedResponse(): void
    {
        $github = new FakeGitHub(new Response(304));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->send('GET', '/user', self::TOKEN));

        self::assertSame(UnexpectedResponseException::class, $failure::class);
    }

    public function testAListFollowsTheNextLinkAcrossPages(): void
    {
        $github = new FakeGitHub(
            FakeGitHub::json([['id' => 1], ['id' => 2]], 200, ['Link' => '<https://api.github.com/user/memberships/orgs?state=active&per_page=100&page=2>; rel="next", <https://api.github.com/user/memberships/orgs?state=active&per_page=100&page=2>; rel="last"']),
            FakeGitHub::json([['id' => 3]], 200, ['Link' => '<https://api.github.com/user/memberships/orgs?state=active&per_page=100&page=1>; rel="first"']),
        );

        $items = new Transport($github->client)->fetchList('/user/memberships/orgs', self::TOKEN, ['state' => 'active']);

        self::assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $items);
        self::assertSame('https://api.github.com/user/memberships/orgs?state=active&per_page=100', (string) $github->request(0)->getUri());
        self::assertSame('https://api.github.com/user/memberships/orgs?state=active&per_page=100&page=2', (string) $github->request(1)->getUri());
        self::assertSame('Bearer ' . self::TOKEN, $github->request(1)->getHeaderLine('Authorization'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function foreignNextLinks(): array
    {
        return [
            'another host' => ['https://example.com/user/repos?page=2'],
            'plain http' => ['http://api.github.com/user/repos?page=2'],
            'look-alike host' => ['https://api.github.com.example.com/user/repos?page=2'],
            'user info' => ['https://api.github.com@example.com/user/repos?page=2'],
        ];
    }

    #[DataProvider('foreignNextLinks')]
    public function testANextLinkOutsideTheApiHostIsRefusedAndNeverFollowed(string $next): void
    {
        $github = new FakeGitHub(
            FakeGitHub::json([['id' => 1]], 200, ['Link' => "<$next>; rel=\"next\""]),
            FakeGitHub::json([['id' => 2]]),
        );

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchList('/user/repos', self::TOKEN));

        self::assertSame(UnexpectedResponseException::class, $failure::class);
        self::assertSame('GitHub API request GET /user/repos returned a next page link outside https://api.github.com.', $failure->getMessage());
        self::assertSame(1, $github->requestCount());
    }

    public function testANextLinkAlreadyVisitedStopsThePagination(): void
    {
        $first = 'https://api.github.com/user/repos?per_page=100';
        $second = 'https://api.github.com/user/repos?per_page=100&page=2';
        $github = new FakeGitHub(
            FakeGitHub::json([['id' => 1]], 200, ['Link' => "<$second>; rel=\"next\""]),
            FakeGitHub::json([['id' => 2]], 200, ['Link' => "<$first>; rel=\"next\""]),
            FakeGitHub::json([['id' => 1]]),
        );

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchList('/user/repos', self::TOKEN));

        self::assertSame(UnexpectedResponseException::class, $failure::class);
        self::assertSame('GitHub API request GET /user/repos returned a next page link already visited.', $failure->getMessage());
        self::assertSame(2, $github->requestCount());
    }

    public function testAWrappedListIsReadFromItsKey(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['total_count' => 1, 'repositories' => [['id' => 9]]]));

        $items = new Transport($github->client)->fetchList('/installation/repositories', self::TOKEN, itemsKey: 'repositories');

        self::assertSame([['id' => 9]], $items);
    }

    /**
     * @return array<string, array{mixed, ?string}>
     */
    public static function malformedLists(): array
    {
        return [
            'an object instead of a list' => [['id' => 1], null],
            'a list item that is not an object' => [[['id' => 1], 'acme'], null],
            'a wrapper without its key' => [['total_count' => 0], 'repositories'],
        ];
    }

    #[DataProvider('malformedLists')]
    public function testAListOfTheWrongShapeIsAnUnexpectedResponse(mixed $body, ?string $itemsKey): void
    {
        $github = new FakeGitHub(FakeGitHub::json($body));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchList('/user/repos', self::TOKEN, itemsKey: $itemsKey));

        self::assertSame(UnexpectedResponseException::class, $failure::class);
    }

    public function testAWrapperWithoutItsKeyIsRefusedNamingTheKey(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['total_count' => 0]));

        $failure = self::thrownBy(static fn () => new Transport($github->client)->fetchList('/user/installations', self::TOKEN, itemsKey: 'installations'));

        self::assertSame(UnexpectedResponseException::class, $failure::class);
        self::assertSame('GitHub API request GET /user/installations returned a body that is not an object holding a JSON array under "installations".', $failure->getMessage());
    }

    public function testTheDefaultClientBoundsTimeAndFollowsRedirectsOnlyOverHttps(): void
    {
        $client = Transport::defaultClient();

        self::assertSame(15, $client->getConfig('timeout'));
        self::assertSame(5, $client->getConfig('connect_timeout'));
        self::assertFalse($client->getConfig('http_errors'));
        self::assertSame(['max' => 5, 'protocols' => ['https']], $client->getConfig('allow_redirects'));
    }


    public function testTheTokenFormIsPostedToTheOneTokenEndpointWithoutFollowingRedirects(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['access_token' => 'gho_a']));

        $answer = new Transport($github->client)->postTokenForm(['client_id' => 'id', 'code' => 'c o&de']);

        $request = $github->request();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://github.com/login/oauth/access_token', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('zephyrus-framework/github', $request->getHeaderLine('User-Agent'));
        self::assertFalse($request->hasHeader('Authorization'));
        self::assertSame('client_id=id&code=c+o%26de', (string) $request->getBody());
        self::assertSame(['status' => 200, 'body' => ['access_token' => 'gho_a']], $answer);
    }

    public function testTheTokenAnswerKeepsItsStatusAndAnEmptyBodyWhenTheBodyIsNotAnObject(): void
    {
        $github = new FakeGitHub(new Response(500, [], 'gateway down'), FakeGitHub::json(['a', 'b'], 200));
        $transport = new Transport($github->client);

        self::assertSame(['status' => 500, 'body' => []], $transport->postTokenForm(['client_id' => 'id']));
        self::assertSame(['status' => 200, 'body' => []], $transport->postTokenForm(['client_id' => 'id']));
    }

    public function testATokenTransportFailureNamesNoFormField(): void
    {
        $github = new FakeGitHub(FakeGitHub::connectionFailure());

        $refusal = self::thrownBy(static fn () => new Transport($github->client)->postTokenForm(['client_secret' => 'hunter2']));

        self::assertSame(GitHubException::class, $refusal::class);
        self::assertSame('GitHub API request POST /login/oauth/access_token failed (ConnectException): cURL error 28: Operation timed out after 15000 milliseconds for https://github.com/login/oauth/access_token.', $refusal->getMessage());
    }

    /**
     * Returns the runtime's own message for a body json_decode() refuses, which differs between PHP versions.
     */
    private static function jsonError(string $body): string
    {
        try {
            json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $e->getMessage();
        }
        self::fail('expected the body to be invalid JSON');
    }
}
