<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\App\Installation;
use Zephyrus\GitHub\Exception\ApiException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\GitHubClient;
use Zephyrus\GitHub\Model\Account;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\FakeGitHub;
use Zephyrus\GitHub\Tests\Support\Payloads;
use Zephyrus\GitHub\Tests\Support\RecordsTraceArguments;

final class GitHubClientTest extends TestCase
{
    use CatchesThrowables;
    use RecordsTraceArguments;

    private const string TOKEN = 'gho_exampleUserToken789';

    public function testAnEmptyTokenIsRefused(): void
    {
        $refusal = self::thrownBy(static fn () => new GitHubClient('', new FakeGitHub()->client));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('A GitHub token must be a non-empty string of visible ASCII characters.', $refusal->getMessage());
    }

    public function testADumpOfTheClientNeverShowsTheToken(): void
    {
        $client = new GitHubClient(self::TOKEN, new FakeGitHub()->client);

        ob_start();
        var_dump($client);
        $dumped = (string) ob_get_clean();

        self::assertStringNotContainsString(self::TOKEN, $dumped);
        self::assertStringNotContainsString(self::TOKEN, print_r($client, true));
    }

    public function testJsonEncodingMasksTheToken(): void
    {
        $client = new GitHubClient(self::TOKEN, new FakeGitHub()->client);

        self::assertSame('{"token":"********"}', json_encode($client, JSON_THROW_ON_ERROR));
    }

    public function testTheAuthenticatedUserIsReadWithTheToken(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::user()));

        $user = new GitHubClient(self::TOKEN, $github->client)->getAuthenticatedUser();

        self::assertSame('octo-example', $user->login);
        self::assertSame('GET', $github->request()->getMethod());
        self::assertSame('https://api.github.com/user', (string) $github->request()->getUri());
        self::assertSame('Bearer ' . self::TOKEN, $github->request()->getHeaderLine('Authorization'));
    }

    public function testTheUserAgentGivenToTheClientIsSent(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::user()));

        new GitHubClient(self::TOKEN, $github->client, 'example-app/2.0')->getAuthenticatedUser();

        self::assertSame('example-app/2.0', $github->request()->getHeaderLine('User-Agent'));
    }

    public function testABotProfileIsRequestedWithItsBracketsEncoded(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::user(['login' => 'dependabot[bot]', 'type' => 'Bot'])));

        $user = new GitHubClient(self::TOKEN, $github->client)->getUser('dependabot[bot]');

        self::assertSame('dependabot[bot]', $user->login);
        self::assertSame('https://api.github.com/users/dependabot%5Bbot%5D', (string) $github->request()->getUri());
    }

    public function testANullUserAgentSendsThePackageName(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::user()));

        new GitHubClient(self::TOKEN, $github->client, null)->getAuthenticatedUser();

        self::assertSame('zephyrus-framework/github', $github->request()->getHeaderLine('User-Agent'));
    }

    public function testAUserProfileIsReadByLogin(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::user()));

        $user = new GitHubClient(self::TOKEN, $github->client)->getUser('octo-example');

        self::assertSame(1001, $user->id);
        self::assertSame('https://api.github.com/users/octo-example', (string) $github->request()->getUri());
    }

    public function testOnlyVerifiedEmailsAreReturnedByDefault(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([
            Payloads::email(),
            Payloads::email(['email' => 'old@example.com', 'primary' => false, 'verified' => false]),
        ]));

        $emails = new GitHubClient(self::TOKEN, $github->client)->getEmails();

        self::assertSame(['person@example.com'], array_map(static fn ($email) => $email->email, $emails));
        self::assertSame('https://api.github.com/user/emails?per_page=100', (string) $github->request()->getUri());
    }

    public function testUnverifiedEmailsAreReturnedOnRequest(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([
            Payloads::email(),
            Payloads::email(['email' => 'old@example.com', 'primary' => false, 'verified' => false]),
        ]));

        $emails = new GitHubClient(self::TOKEN, $github->client)->getEmails(verifiedOnly: false);

        self::assertSame(['person@example.com', 'old@example.com'], array_map(static fn ($email) => $email->email, $emails));
    }

    public function testOrganizationListItemsBecomeOrganizationAccounts(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([Payloads::without(Payloads::account(), 'type')]));

        $organizations = new GitHubClient(self::TOKEN, $github->client)->getOrganizations();

        self::assertSame('acme', $organizations[0]->login);
        self::assertTrue($organizations[0]->isOrganization());
        self::assertSame('https://api.github.com/user/orgs?per_page=100', (string) $github->request()->getUri());
    }

    public function testOrganizationsAreFilteredOnTheActiveMembershipRole(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([
            ['state' => 'active', 'role' => 'admin', 'organization' => Payloads::without(Payloads::account(), 'type')],
            ['state' => 'active', 'role' => 'member', 'organization' => Payloads::without(Payloads::account(['login' => 'globex', 'id' => 2002]), 'type')],
        ]));

        $organizations = new GitHubClient(self::TOKEN, $github->client)->getOrganizations('admin');

        self::assertSame(['acme'], array_map(static fn (Account $account) => $account->login, $organizations));
        self::assertTrue($organizations[0]->isOrganization());
        self::assertSame('https://api.github.com/user/memberships/orgs?state=active&per_page=100', (string) $github->request()->getUri());
    }

    public function testAMembershipWithoutRoleIsRefusedNamingTheMembership(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([['state' => 'active', 'organization' => Payloads::account()]]));

        $refusal = self::thrownBy(static fn () => new GitHubClient(self::TOKEN, $github->client)->getOrganizations('admin'));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('Cannot build OrganizationMembership: field "role" is missing or is not a string.', $refusal->getMessage());
    }

    public function testAnUnknownOrganizationRoleIsRefusedBeforeAnyRequest(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([]));

        $refusal = self::thrownBy(static fn () => new GitHubClient(self::TOKEN, $github->client)->getOrganizations('owner'));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The organization role must be "admin" or "member".', $refusal->getMessage());
        self::assertSame(0, $github->requestCount());
    }

    public function testAnOrganizationMembershipIsReadByLogin(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::membership(['role' => 'member'])));

        $membership = new GitHubClient(self::TOKEN, $github->client)->getOrganizationMembership('acme');

        self::assertSame('member', $membership->role);
        self::assertSame(2001, $membership->organization->id);
        self::assertSame('https://api.github.com/user/memberships/orgs/acme', (string) $github->request()->getUri());
    }

    public function testTheMembershipOfANonMemberIsNotFound(): void
    {
        $client = new GitHubClient(self::TOKEN, new FakeGitHub(FakeGitHub::json(['message' => 'Not Found'], 404))->client);

        $refusal = self::thrownBy(static fn () => $client->getOrganizationMembership('acme'));

        self::assertSame(NotFoundException::class, $refusal::class);
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function userAccounts(): array
    {
        return [
            'the signed-in user' => [1001, true],
            'the same login with another id' => [1002, false],
        ];
    }

    #[DataProvider('userAccounts')]
    public function testAUserAccountIsAdministeredOnlyByTheUserWithItsId(int $accountId, bool $administered): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::user()));
        $account = Account::fromArray(Payloads::account(['login' => 'octo-example', 'id' => $accountId, 'type' => 'User']));

        $result = new GitHubClient(self::TOKEN, $github->client)->canAdminister($account);

        self::assertSame($administered, $result);
        self::assertSame('https://api.github.com/user', (string) $github->request()->getUri());
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function organizationMemberships(): array
    {
        return [
            'active admin' => [[], true],
            'pending admin' => [['state' => 'pending'], false],
            'active member' => [['role' => 'member'], false],
            'the same login with another id' => [['organization' => Payloads::without(Payloads::account(['id' => 2999]), 'type')], false],
        ];
    }

    /**
     * @param array<string, mixed> $membership
     */
    #[DataProvider('organizationMemberships')]
    public function testAnOrganizationAccountNeedsAnActiveAdminMembershipOfThatId(array $membership, bool $administered): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::membership($membership)));

        $result = new GitHubClient(self::TOKEN, $github->client)->canAdminister(Account::fromArray(Payloads::account()));

        self::assertSame($administered, $result);
        self::assertSame('https://api.github.com/user/memberships/orgs/acme', (string) $github->request()->getUri());
    }

    public function testANonMemberDoesNotAdministerTheOrganization(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Not Found'], 404));

        self::assertFalse(new GitHubClient(self::TOKEN, $github->client)->canAdminister(Account::fromArray(Payloads::account())));
    }

    public function testARefusedOrganizationCheckPropagatesInsteadOfMeaningNo(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Although you appear to have the correct authorization credentials, the `acme` organization has enabled OAuth App access restrictions.'], 403));
        $client = new GitHubClient(self::TOKEN, $github->client);

        $refusal = self::thrownBy(static fn () => $client->canAdminister(Account::fromArray(Payloads::account())));

        self::assertSame(ApiException::class, $refusal::class);
        self::assertSame(403, $refusal->getStatusCode());
    }

    public function testAnAccountOfAnotherTypeIsNeverAdministered(): void
    {
        $github = new FakeGitHub();

        $result = new GitHubClient(self::TOKEN, $github->client)->canAdminister(Account::fromArray(Payloads::account(['type' => 'Enterprise'])));

        self::assertFalse($result);
        self::assertSame(0, $github->requestCount());
    }

    public function testAnOrganizationProfileIsReadByLogin(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::organization()));

        $organization = new GitHubClient(self::TOKEN, $github->client)->getOrganization('acme');

        self::assertSame('Acme', $organization->name);
        self::assertSame('https://api.github.com/orgs/acme', (string) $github->request()->getUri());
    }

    public function testSocialAccountsAreListedByLogin(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([Payloads::socialAccount()]));

        $accounts = new GitHubClient(self::TOKEN, $github->client)->getSocialAccounts('octo-example');

        self::assertSame('mastodon', $accounts[0]->provider);
        self::assertSame('https://api.github.com/users/octo-example/social_accounts?per_page=100', (string) $github->request()->getUri());
    }

    /**
     * @return array<string, array{\Closure(GitHubClient): array<mixed>, string, mixed}>
     */
    public static function repositoryLists(): array
    {
        return [
            'the user\'s repositories' => [
                static fn (GitHubClient $client): array => $client->getRepositories(),
                'https://api.github.com/user/repos?per_page=100',
                [Payloads::repository()],
            ],
            'an organization\'s repositories' => [
                static fn (GitHubClient $client): array => $client->getOrganizationRepositories('acme'),
                'https://api.github.com/orgs/acme/repos?per_page=100',
                [Payloads::repository()],
            ],
            'an installation\'s repositories' => [
                static fn (GitHubClient $client): array => $client->getInstallationRepositories(),
                'https://api.github.com/installation/repositories?per_page=100',
                ['total_count' => 1, 'repositories' => [Payloads::repository()]],
            ],
        ];
    }

    /**
     * @param \Closure(GitHubClient): array<mixed> $list
     */
    #[DataProvider('repositoryLists')]
    public function testRepositoryListsAreReadFromTheirEndpoint(\Closure $list, string $url, mixed $answer): void
    {
        $github = new FakeGitHub(FakeGitHub::json($answer));

        $repositories = $list(new GitHubClient(self::TOKEN, $github->client));

        self::assertSame(['acme/widget'], array_map(static fn ($repository) => $repository->fullName, $repositories));
        self::assertSame($url, (string) $github->request()->getUri());
    }

    public function testTheUserInstallationsAreReadFromTheirWrappedList(): void
    {
        $github = new FakeGitHub(
            FakeGitHub::json(['total_count' => 2, 'installations' => [Payloads::installation()]], headers: ['Link' => '<https://api.github.com/user/installations?per_page=100&page=2>; rel="next"']),
            FakeGitHub::json(['total_count' => 2, 'installations' => [Payloads::installation(['id' => 78])]]),
        );

        $installations = new GitHubClient(self::TOKEN, $github->client)->getUserInstallations();

        self::assertSame([77, 78], array_map(static fn (Installation $installation): int => $installation->id, $installations));
        self::assertSame('https://api.github.com/user/installations?per_page=100', (string) $github->request()->getUri());
    }

    public function testARepositoryIsReadByOwnerAndName(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::repository()));

        $repository = new GitHubClient(self::TOKEN, $github->client)->getRepository('acme', 'widget');

        self::assertSame(3001, $repository->id);
        self::assertSame('https://api.github.com/repos/acme/widget', (string) $github->request()->getUri());
    }

    public function testBranchesAreListed(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([Payloads::branch()]));

        $branches = new GitHubClient(self::TOKEN, $github->client)->getBranches('acme', 'widget');

        self::assertSame('main', $branches[0]->name);
        self::assertSame('https://api.github.com/repos/acme/widget/branches?per_page=100', (string) $github->request()->getUri());
    }

    public function testReleasesAreListed(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([Payloads::release()]));

        $releases = new GitHubClient(self::TOKEN, $github->client)->getReleases('acme', 'widget');

        self::assertSame('v1.2.0', $releases[0]->tagName);
        self::assertSame('https://api.github.com/repos/acme/widget/releases?per_page=100', (string) $github->request()->getUri());
    }

    public function testAZipballIsDownloadedFromTheEncodedRefIntoTheChosenFile(): void
    {
        $directory = sys_get_temp_dir() . '/zephyrus-github-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $github = new FakeGitHub(new Response(200, [], 'PK-archive-bytes'));

        try {
            new GitHubClient(self::TOKEN, $github->client)->downloadZipball('acme', 'widget', 'release/v1+1', $directory . '/archive.zip');
            $written = file_get_contents($directory . '/archive.zip');
        } finally {
            @unlink($directory . '/archive.zip');
            rmdir($directory);
        }

        self::assertSame('PK-archive-bytes', $written);
        self::assertSame('https://api.github.com/repos/acme/widget/zipball/release/v1%2B1', (string) $github->request()->getUri());
    }

    public function testARepositoryDispatchSendsAnEmptyPayloadAsAnObject(): void
    {
        $github = new FakeGitHub(new Response(204));

        new GitHubClient(self::TOKEN, $github->client)->dispatchRepositoryEvent('acme', 'widget', 'deploy');

        self::assertSame('POST', $github->request()->getMethod());
        self::assertSame('https://api.github.com/repos/acme/widget/dispatches', (string) $github->request()->getUri());
        self::assertSame('{"event_type":"deploy","client_payload":{}}', (string) $github->request()->getBody());
    }

    public function testARepositoryDispatchCarriesTheClientPayload(): void
    {
        $github = new FakeGitHub(new Response(204));

        new GitHubClient(self::TOKEN, $github->client)->dispatchRepositoryEvent('acme', 'widget', 'deploy', ['environment' => 'staging']);

        self::assertSame(['event_type' => 'deploy', 'client_payload' => ['environment' => 'staging']], $github->sentJson());
    }

    public function testAnIssueIsCreatedWithTrimmedLabels(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::issue(), 201));

        $issue = new GitHubClient(self::TOKEN, $github->client)->createIssue('acme', 'widget', 'Broken build', 'The build fails on main.', [' bug ', '', 'ci']);

        self::assertSame(42, $issue->number);
        self::assertSame('https://api.github.com/repos/acme/widget/issues', (string) $github->request()->getUri());
        self::assertSame(['title' => 'Broken build', 'body' => 'The build fails on main.', 'labels' => ['bug', 'ci']], $github->sentJson());
    }

    public function testAnIssueWithoutBodyNorLabelsSendsTheTitleOnly(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(Payloads::issue(), 201));

        new GitHubClient(self::TOKEN, $github->client)->createIssue('acme', 'widget', 'Broken build');

        self::assertSame(['title' => 'Broken build'], $github->sentJson());
    }

    public function testLabelsAreAddedToAnIssueTrimmed(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([['name' => 'bug']]));

        new GitHubClient(self::TOKEN, $github->client)->addIssueLabels('acme', 'widget', 42, [' bug', '  ']);

        self::assertSame('https://api.github.com/repos/acme/widget/issues/42/labels', (string) $github->request()->getUri());
        self::assertSame(['labels' => ['bug']], $github->sentJson());
    }

    public function testACreatedLabelReturnsTrueAndSendsALowercaseColorWithoutHash(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['id' => 1, 'name' => 'triage'], 201));

        $created = new GitHubClient(self::TOKEN, $github->client)->ensureLabel('acme', 'widget', ' triage ', '#A1B2C3', 'Needs a first look');

        self::assertTrue($created);
        self::assertSame('https://api.github.com/repos/acme/widget/labels', (string) $github->request()->getUri());
        self::assertSame(['name' => 'triage', 'color' => 'a1b2c3', 'description' => 'Needs a first look'], $github->sentJson());
    }

    public function testALabelWithoutDescriptionSendsNone(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['id' => 1, 'name' => 'triage'], 201));

        new GitHubClient(self::TOKEN, $github->client)->ensureLabel('acme', 'widget', 'triage');

        self::assertSame(['name' => 'triage', 'color' => 'ededed'], $github->sentJson());
    }

    public function testAnExistingLabelReturnsFalse(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([
            'message' => 'Validation Failed',
            'errors' => [['resource' => 'Label', 'code' => 'already_exists', 'field' => 'name']],
        ], 422));

        $created = new GitHubClient(self::TOKEN, $github->client)->ensureLabel('acme', 'widget', 'triage');

        self::assertFalse($created);
    }

    /**
     * @return array<string, array{list<array<string, string>>}>
     */
    public static function otherLabelRefusals(): array
    {
        return [
            'a refused description' => [[['resource' => 'Label', 'code' => 'invalid', 'field' => 'description']]],
            'an existing name and a refused description' => [[
                ['resource' => 'Label', 'code' => 'already_exists', 'field' => 'name'],
                ['resource' => 'Label', 'code' => 'invalid', 'field' => 'description'],
            ]],
            'no errors at all' => [[]],
        ];
    }

    /**
     * @param list<array<string, string>> $errors
     */
    #[DataProvider('otherLabelRefusals')]
    public function testAnyOther422OnALabelIsThrown(array $errors): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Validation Failed', 'errors' => $errors], 422));

        $failure = self::thrownBy(static fn () => new GitHubClient(self::TOKEN, $github->client)->ensureLabel('acme', 'widget', 'triage', 'ededed', 'Too long'));

        self::assertSame(ApiException::class, $failure::class);
        self::assertSame(422, $failure->getStatusCode());
    }

    public function testARequestReachesAnyEndpointWithTheTokenAndReturnsTheDecodedBody(): void
    {
        $github = new FakeGitHub(FakeGitHub::json(['names' => ['php']]));

        $body = new GitHubClient(self::TOKEN, $github->client)->request('GET', '/repos/acme/widget/topics', ['per_page' => 5]);

        self::assertSame(['names' => ['php']], $body);
        self::assertSame('GET', $github->request()->getMethod());
        self::assertSame('https://api.github.com/repos/acme/widget/topics?per_page=5', (string) $github->request()->getUri());
        self::assertSame('Bearer ' . self::TOKEN, $github->request()->getHeaderLine('Authorization'));
    }

    public function testARequestSendsItsJsonBodyAndReturnsAListAnswer(): void
    {
        $github = new FakeGitHub(FakeGitHub::json([['name' => 'bug']]));

        $body = new GitHubClient(self::TOKEN, $github->client)->request('post', '/repos/acme/widget/issues/42/labels', json: ['bug']);

        self::assertSame([['name' => 'bug']], $body);
        self::assertSame('POST', $github->request()->getMethod());
        self::assertSame(['bug'], $github->sentJson());
    }

    /**
     * @return array<string, array{Response}>
     */
    public static function emptyAnswers(): array
    {
        return [
            'no content' => [new Response(204)],
            'an empty body' => [new Response(200, [], ' ')],
        ];
    }

    #[DataProvider('emptyAnswers')]
    public function testARequestAnsweredWithAnEmptyBodyReturnsNull(Response $answer): void
    {
        $github = new FakeGitHub($answer);

        self::assertNull(new GitHubClient(self::TOKEN, $github->client)->request('DELETE', '/repos/acme/widget/subscription'));
    }

    public function testARequestAnsweredWithAJsonScalarIsUnexpected(): void
    {
        $client = new GitHubClient(self::TOKEN, new FakeGitHub(FakeGitHub::json('pong'))->client);

        $refusal = self::thrownBy(static fn () => $client->request('GET', '/zen'));

        self::assertSame(UnexpectedResponseException::class, $refusal::class);
        self::assertSame('GitHub API request GET /zen returned a body that is neither a JSON object nor a JSON array.', $refusal->getMessage());
    }

    public function testARefusedRequestKeepsItsBodyOutOfItsTraceArguments(): void
    {
        $client = new GitHubClient(self::TOKEN, new FakeGitHub(FakeGitHub::json(['message' => 'Validation Failed'], 422))->client);

        $refusal = self::thrownBy(static fn () => $client->request('PATCH', '/repos/acme/widget/hooks/1', json: ['config' => ['secret' => 'example-webhook-secret']]));

        self::assertSame(ApiException::class, $refusal::class);
        self::assertStringNotContainsString('example-webhook-secret', self::traceOf($refusal));
    }

    public function testARequestRefusedByGitHubThrowsLikeAnyOtherCall(): void
    {
        $client = new GitHubClient(self::TOKEN, new FakeGitHub(FakeGitHub::json(['message' => 'Not Found'], 404))->client);

        $refusal = self::thrownBy(static fn () => $client->request('GET', '/repos/acme/secret'));

        self::assertSame(NotFoundException::class, $refusal::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hostLookalikePaths(): array
    {
        return [
            'a protocol-relative path' => ['//example.com/user'],
            'a path with userinfo' => ['/@example.com/user'],
        ];
    }

    #[DataProvider('hostLookalikePaths')]
    public function testARequestPathNeverLeavesTheApiHost(string $path): void
    {
        $github = new FakeGitHub(FakeGitHub::json([]));

        new GitHubClient(self::TOKEN, $github->client)->request('GET', $path);

        self::assertSame('api.github.com', $github->request()->getUri()->getHost());
        self::assertSame($path, $github->request()->getUri()->getPath());
    }

    /**
     * @return array<string, array{\Closure(GitHubClient): mixed, string}>
     */
    public static function refusedArguments(): array
    {
        $owner = 'The repository owner must be 1 to 39 ASCII letters, digits, hyphens or underscores, neither first nor last, optionally followed by "[bot]".';
        $repository = 'The repository name must be 1 to 100 ASCII letters, digits, ".", "_" or "-", and cannot be "." or "..".';
        $userLogin = 'The user login must be 1 to 39 ASCII letters, digits, hyphens or underscores, neither first nor last, optionally followed by "[bot]".';
        $organizationLogin = 'The organization login must be 1 to 39 ASCII letters, digits, hyphens or underscores, neither first nor last, optionally followed by "[bot]".';
        $ref = 'The git ref must be 1 to 255 bytes of UTF-8 without whitespace or control characters, and cannot have an empty, "." or ".." segment between slashes.';
        $method = 'The HTTP method must be GET, HEAD, POST, PUT, PATCH or DELETE.';
        $path = 'An API path must start with "/" and contain only visible ASCII characters, without "?" or "#": pass the query as an array.';

        return [
            'user profile login' => [static fn (GitHubClient $c) => $c->getUser('../admin'), $userLogin],
            'social accounts login' => [static fn (GitHubClient $c) => $c->getSocialAccounts('-octo'), $userLogin],
            'organization profile login' => [static fn (GitHubClient $c) => $c->getOrganization('acme/repos'), $organizationLogin],
            'organization membership login' => [static fn (GitHubClient $c) => $c->getOrganizationMembership('../acme'), $organizationLogin],
            'organization repositories login' => [static fn (GitHubClient $c) => $c->getOrganizationRepositories(''), $organizationLogin],
            'repository owner' => [static fn (GitHubClient $c) => $c->getRepository('acme/x', 'widget'), $owner],
            'repository name' => [static fn (GitHubClient $c) => $c->getRepository('acme', '..'), $repository],
            'branches repository' => [static fn (GitHubClient $c) => $c->getBranches('acme', 'wid get'), $repository],
            'releases owner' => [static fn (GitHubClient $c) => $c->getReleases('acme-', 'widget'), $owner],
            'zipball ref traversal' => [static fn (GitHubClient $c) => $c->downloadZipball('acme', 'widget', '../x', sys_get_temp_dir() . '/unused.zip'), $ref],
            'dispatch owner' => [static fn (GitHubClient $c) => $c->dispatchRepositoryEvent('', 'widget', 'deploy'), $owner],
            'dispatch event type' => [static fn (GitHubClient $c) => $c->dispatchRepositoryEvent('acme', 'widget', ' '), 'The repository dispatch event type must not be empty.'],
            'issue repository' => [static fn (GitHubClient $c) => $c->createIssue('acme', 'widget/issues', 'Broken build'), $repository],
            'issue title' => [static fn (GitHubClient $c) => $c->createIssue('acme', 'widget', '  '), 'The issue title must not be empty.'],
            'labels owner' => [static fn (GitHubClient $c) => $c->addIssueLabels('ac me', 'widget', 42, ['bug']), $owner],
            'labels issue number' => [static fn (GitHubClient $c) => $c->addIssueLabels('acme', 'widget', 0, ['bug']), 'The issue number must be a positive integer.'],
            'labels all empty' => [static fn (GitHubClient $c) => $c->addIssueLabels('acme', 'widget', 42, [' ', '']), 'At least one non-empty label is required.'],
            'label repository' => [static fn (GitHubClient $c) => $c->ensureLabel('acme', '.', 'triage'), $repository],
            'label name' => [static fn (GitHubClient $c) => $c->ensureLabel('acme', 'widget', '   '), 'The label name must not be empty.'],
            'label color too short' => [static fn (GitHubClient $c) => $c->ensureLabel('acme', 'widget', 'triage', '#fff'), 'The label color must be six hexadecimal digits, with or without a leading "#".'],
            'label color not hexadecimal' => [static fn (GitHubClient $c) => $c->ensureLabel('acme', 'widget', 'triage', 'green1'), 'The label color must be six hexadecimal digits, with or without a leading "#".'],
            'request method' => [static fn (GitHubClient $c) => $c->request('TRACE', '/user'), $method],
            'request method with a line break' => [static fn (GitHubClient $c) => $c->request("GET\r\nX-Injected: 1", '/user'), $method],
            'request absolute url' => [static fn (GitHubClient $c) => $c->request('GET', 'https://example.com/user'), $path],
            'request empty path' => [static fn (GitHubClient $c) => $c->request('GET', ''), $path],
            'request path with a query' => [static fn (GitHubClient $c) => $c->request('GET', '/search/issues?q=widget'), $path],
            'request path with a fragment' => [static fn (GitHubClient $c) => $c->request('GET', '/repos/acme/widget#readme'), $path],
            'request path with a space' => [static fn (GitHubClient $c) => $c->request('GET', '/repos/acme/wid get'), $path],
            'request path with DEL' => [static fn (GitHubClient $c) => $c->request('GET', "/repos/acme/widget\x7f"), $path],
        ];
    }

    /**
     * @param \Closure(GitHubClient): mixed $call
     */
    #[DataProvider('refusedArguments')]
    public function testAnInvalidArgumentIsRefusedBeforeAnyRequest(\Closure $call, string $message): void
    {
        $github = new FakeGitHub(FakeGitHub::json([]));

        $refusal = self::thrownBy(static fn () => $call(new GitHubClient(self::TOKEN, $github->client)));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame($message, $refusal->getMessage());
        self::assertSame(0, $github->requestCount());
    }
}
