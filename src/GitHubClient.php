<?php

declare(strict_types=1);

namespace Zephyrus\GitHub;

use GuzzleHttp\ClientInterface;
use Zephyrus\GitHub\App\Installation;
use Zephyrus\GitHub\Exception\ApiException;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\Http\PathSegment;
use Zephyrus\GitHub\Http\Transport;
use Zephyrus\GitHub\Model\Account;
use Zephyrus\GitHub\Model\Branch;
use Zephyrus\GitHub\Model\Email;
use Zephyrus\GitHub\Model\Issue;
use Zephyrus\GitHub\Model\Organization;
use Zephyrus\GitHub\Model\OrganizationMembership;
use Zephyrus\GitHub\Model\Release;
use Zephyrus\GitHub\Model\Repository;
use Zephyrus\GitHub\Model\SocialAccount;
use Zephyrus\GitHub\Model\User;

/**
 * A GitHub REST API client bound to one token: a user's OAuth token or an App installation token.
 * Every method validates its arguments before any request (\InvalidArgumentException). A refusal from
 * GitHub becomes an ApiException and a transport failure (any Guzzle exception) a GitHubException; an
 * exception thrown by a custom handler or middleware of an injected client propagates unchanged.
 */
final class GitHubClient implements \JsonSerializable
{
    private const array ORGANIZATION_ROLES = ['admin', 'member'];
    private const array REQUEST_METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'];

    private readonly Transport $transport;

    /**
     * @param ?ClientInterface $http the Guzzle client to send through, a client with bounded timeouts when null
     * @param ?string $userAgent the User-Agent header, "zephyrus-framework/github" when null
     * @throws \InvalidArgumentException when the token or the User-Agent cannot travel in a header
     */
    public function __construct(
        #[\SensitiveParameter] private readonly string $token,
        ?ClientInterface $http = null,
        ?string $userAgent = null,
    ) {
        Transport::assertToken($token);
        $this->transport = new Transport($http, $userAgent);
    }

    /**
     * Returns the user the token belongs to (GET /user, user token).
     *
     * @throws GitHubException
     */
    public function getAuthenticatedUser(): User
    {
        return User::fromArray($this->transport->fetchObject('GET', '/user', $this->token));
    }

    /**
     * Returns a user's public profile (GET /users/{login}, any token).
     *
     * @throws GitHubException
     */
    public function getUser(string $login): User
    {
        $path = '/users/' . PathSegment::login($login, 'user login');
        return User::fromArray($this->transport->fetchObject('GET', $path, $this->token));
    }

    /**
     * Returns the authenticated user's email addresses (GET /user/emails, user token with the user:email scope).
     *
     * @return list<Email>
     * @throws GitHubException
     */
    public function getEmails(bool $verifiedOnly = true): array
    {
        $emails = array_map(Email::fromArray(...), $this->transport->fetchList('/user/emails', $this->token));
        return $verifiedOnly ? array_values(array_filter($emails, static fn (Email $email): bool => $email->verified)) : $emails;
    }

    /**
     * Returns the authenticated user's organizations (GET /user/orgs), or with a role, those where the
     * user's active membership has that role (GET /user/memberships/orgs?state=active); user token
     * with the read:org scope.
     *
     * @param ?string $role "admin" or "member"
     * @return list<Account>
     * @throws GitHubException
     */
    public function getOrganizations(?string $role = null): array
    {
        if ($role !== null && !in_array($role, self::ORGANIZATION_ROLES, true)) {
            throw new \InvalidArgumentException('The organization role must be "admin" or "member".');
        }
        if ($role === null) {
            return array_map(self::organizationAccount(...), $this->transport->fetchList('/user/orgs', $this->token));
        }

        $organizations = [];
        foreach ($this->transport->fetchList('/user/memberships/orgs', $this->token, ['state' => 'active']) as $item) {
            $membership = OrganizationMembership::fromArray($item);
            if ($membership->role === $role) {
                $organizations[] = $membership->organization;
            }
        }
        return $organizations;
    }

    /**
     * Returns the authenticated user's membership in an organization (GET /user/memberships/orgs/{org},
     * user token with the read:org scope).
     *
     * @throws NotFoundException when the user is not a member of the organization
     * @throws GitHubException
     */
    public function getOrganizationMembership(string $organization): OrganizationMembership
    {
        $path = '/user/memberships/orgs/' . PathSegment::login($organization, 'organization login');
        return OrganizationMembership::fromArray($this->transport->fetchObject('GET', $path, $this->token));
    }

    /**
     * Tells whether the token's user administers an account, such as an installation's: a "User" account
     * must be the user, an "Organization" one needs the user's active admin membership (read:org scope).
     * Both are compared by id, so a renamed or recycled login never matches; any other type is refused.
     *
     * @throws ApiException when GitHub refuses the check, with 403 when the organization restricts
     *                      OAuth App access (not a "no": show it to the user)
     * @throws GitHubException
     */
    public function canAdminister(Account $account): bool
    {
        if ($account->type === 'User') {
            return $this->getAuthenticatedUser()->id === $account->id;
        }
        if (!$account->isOrganization()) {
            return false;
        }
        try {
            $membership = $this->getOrganizationMembership($account->login);
        } catch (NotFoundException) {
            return false;
        }
        return $membership->isActiveAdmin() && $membership->organization->id === $account->id;
    }

    /**
     * Returns an organization's profile (GET /orgs/{org}, any token).
     *
     * @throws GitHubException
     */
    public function getOrganization(string $login): Organization
    {
        $path = '/orgs/' . PathSegment::login($login, 'organization login');
        return Organization::fromArray($this->transport->fetchObject('GET', $path, $this->token));
    }

    /**
     * Returns the social accounts linked to a user's profile (GET /users/{login}/social_accounts, any token).
     *
     * @return list<SocialAccount>
     * @throws GitHubException
     */
    public function getSocialAccounts(string $login): array
    {
        $path = sprintf('/users/%s/social_accounts', PathSegment::login($login, 'user login'));
        return array_map(SocialAccount::fromArray(...), $this->transport->fetchList($path, $this->token));
    }

    /**
     * Returns the repositories the authenticated user can access (GET /user/repos, user token). An
     * installation token gets a 403 here: use getInstallationRepositories().
     *
     * @return list<Repository>
     * @throws GitHubException
     */
    public function getRepositories(): array
    {
        return array_map(Repository::fromArray(...), $this->transport->fetchList('/user/repos', $this->token));
    }

    /**
     * Returns an organization's repositories visible to the token (GET /orgs/{org}/repos, any token).
     *
     * @return list<Repository>
     * @throws GitHubException
     */
    public function getOrganizationRepositories(string $organization): array
    {
        $path = sprintf('/orgs/%s/repos', PathSegment::login($organization, 'organization login'));
        return array_map(Repository::fromArray(...), $this->transport->fetchList($path, $this->token));
    }

    /**
     * Returns the repositories an App installation can access (GET /installation/repositories, installation token).
     *
     * @return list<Repository>
     * @throws GitHubException
     */
    public function getInstallationRepositories(): array
    {
        $items = $this->transport->fetchList('/installation/repositories', $this->token, itemsKey: 'repositories');
        return array_map(Repository::fromArray(...), $items);
    }

    /**
     * Returns the installations of the App the user can access (GET /user/installations), with a user
     * token issued through the GitHub App itself (its client ID and secret, or user authorization
     * requested during installation): an OAuth App token gets a 403, while canAdminister() works with
     * any user token.
     *
     * @return list<Installation>
     * @throws GitHubException
     */
    public function getUserInstallations(): array
    {
        $items = $this->transport->fetchList('/user/installations', $this->token, itemsKey: 'installations');
        return array_map(Installation::fromArray(...), $items);
    }

    /**
     * Returns a repository (GET /repos/{owner}/{repo}, a token that can read it).
     *
     * @throws GitHubException
     */
    public function getRepository(string $owner, string $repo): Repository
    {
        return Repository::fromArray($this->transport->fetchObject('GET', self::repositoryPath($owner, $repo), $this->token));
    }

    /**
     * Returns every branch of a repository (GET /repos/{owner}/{repo}/branches, a token that can read it).
     *
     * @return list<Branch>
     * @throws GitHubException
     */
    public function getBranches(string $owner, string $repo): array
    {
        $path = self::repositoryPath($owner, $repo) . '/branches';
        return array_map(Branch::fromArray(...), $this->transport->fetchList($path, $this->token));
    }

    /**
     * Returns every release of a repository (GET /repos/{owner}/{repo}/releases, a token that can read it).
     *
     * @return list<Release>
     * @throws GitHubException
     */
    public function getReleases(string $owner, string $repo): array
    {
        $path = self::repositoryPath($owner, $repo) . '/releases';
        return array_map(Release::fromArray(...), $this->transport->fetchList($path, $this->token));
    }

    /**
     * Downloads a repository's ZIP archive at a ref into the given file, replacing it if it exists,
     * readable and writable by its owner only (GET /repos/{owner}/{repo}/zipball/{ref}, a token that
     * can read the repository).
     *
     * @param string $targetFile the exact file to write, in an existing writable directory
     * @throws GitHubException
     */
    public function downloadZipball(string $owner, string $repo, string $ref, string $targetFile): void
    {
        $path = self::repositoryPath($owner, $repo) . '/zipball/' . PathSegment::ref($ref);
        $this->transport->download($path, $this->token, $targetFile);
    }

    /**
     * Triggers a repository_dispatch event (POST /repos/{owner}/{repo}/dispatches, a token with write access to contents).
     *
     * @param array<string, mixed> $clientPayload sent as the event's client_payload object
     * @throws GitHubException
     */
    public function dispatchRepositoryEvent(string $owner, string $repo, string $eventType, array $clientPayload = []): void
    {
        $path = self::repositoryPath($owner, $repo) . '/dispatches';
        if (trim($eventType) === '') {
            throw new \InvalidArgumentException('The repository dispatch event type must not be empty.');
        }
        $this->transport->send('POST', $path, $this->token, json: [
            'event_type' => $eventType,
            'client_payload' => (object) $clientPayload,
        ]);
    }

    /**
     * Opens an issue (POST /repos/{owner}/{repo}/issues, a token with write access to issues).
     *
     * @param list<string> $labels trimmed, empty ones dropped
     * @throws GitHubException
     */
    public function createIssue(string $owner, string $repo, string $title, string $body = '', array $labels = []): Issue
    {
        $path = self::repositoryPath($owner, $repo) . '/issues';
        if (trim($title) === '') {
            throw new \InvalidArgumentException('The issue title must not be empty.');
        }
        $issue = ['title' => $title];
        if ($body !== '') {
            $issue['body'] = $body;
        }
        $labels = self::normalizedLabels($labels);
        if ($labels !== []) {
            $issue['labels'] = $labels;
        }
        return Issue::fromArray($this->transport->fetchObject('POST', $path, $this->token, json: $issue));
    }

    /**
     * Adds labels to an issue, which emits an issues.labeled event
     * (POST /repos/{owner}/{repo}/issues/{number}/labels, a token with write access to issues).
     *
     * @param list<string> $labels trimmed, empty ones dropped; at least one must remain
     * @throws GitHubException
     */
    public function addIssueLabels(string $owner, string $repo, int $issueNumber, array $labels): void
    {
        $path = self::repositoryPath($owner, $repo);
        if ($issueNumber < 1) {
            throw new \InvalidArgumentException('The issue number must be a positive integer.');
        }
        $labels = self::normalizedLabels($labels);
        if ($labels === []) {
            throw new \InvalidArgumentException('At least one non-empty label is required.');
        }
        $this->transport->send('POST', sprintf('%s/issues/%d/labels', $path, $issueNumber), $this->token, json: ['labels' => $labels]);
    }

    /**
     * Creates a label unless one with that name exists (POST /repos/{owner}/{repo}/labels, a token with
     * write access to issues). Returns true when created, false when it already existed.
     *
     * @param string $color six hexadecimal digits, with or without a leading "#"
     * @throws ApiException when GitHub refuses the label for any other reason
     * @throws GitHubException
     */
    public function ensureLabel(string $owner, string $repo, string $name, string $color = 'ededed', string $description = ''): bool
    {
        $path = self::repositoryPath($owner, $repo) . '/labels';
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('The label name must not be empty.');
        }
        $color = str_starts_with($color, '#') ? substr($color, 1) : $color;
        if (preg_match('/^[0-9A-Fa-f]{6}\z/', $color) !== 1) {
            throw new \InvalidArgumentException('The label color must be six hexadecimal digits, with or without a leading "#".');
        }
        $label = ['name' => $name, 'color' => strtolower($color)];
        if ($description !== '') {
            $label['description'] = $description;
        }

        try {
            $this->transport->send('POST', $path, $this->token, json: $label);
            return true;
        } catch (ApiException $e) {
            if ($e->getStatusCode() === 422 && self::onlyAlreadyExists($e->getErrors())) {
                return false;
            }
            throw $e;
        }
    }

    /**
     * Sends a request to any endpoint of api.github.com with this client's token, and returns the
     * decoded JSON body, or null when the body is empty (a 204, for example).
     *
     * @param string $path the API path, starting with "/", with every segment built from data
     *                     encoded by rawurlencode()
     * @param array<string, scalar> $query
     * @param ?array<array-key, mixed> $json the body, sent as JSON when not null
     * @return ?array<array-key, mixed>
     * @throws \InvalidArgumentException when the method or the path is invalid
     * @throws GitHubException
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        #[\SensitiveParameter] ?array $json = null,
    ): ?array
    {
        $method = strtoupper($method);
        if (!in_array($method, self::REQUEST_METHODS, true)) {
            throw new \InvalidArgumentException('The HTTP method must be GET, HEAD, POST, PUT, PATCH or DELETE.');
        }
        if (preg_match('~^/[\x21-\x7e]*\z~', $path) !== 1 || strpbrk($path, '?#') !== false) {
            throw new \InvalidArgumentException('An API path must start with "/" and contain only visible ASCII characters, without "?" or "#": pass the query as an array.');
        }
        return $this->transport->fetchJson($method, $path, $this->token, $query, $json);
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['token' => '********'];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    private static function repositoryPath(string $owner, string $repo): string
    {
        return sprintf('/repos/%s/%s', PathSegment::login($owner, 'repository owner'), PathSegment::repository($repo));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function organizationAccount(array $payload): Account
    {
        return Account::fromArray($payload + ['type' => 'Organization']);
    }

    /**
     * @param list<string> $labels
     * @return list<string>
     */
    private static function normalizedLabels(array $labels): array
    {
        return array_values(array_filter(array_map(trim(...), $labels), static fn (string $label): bool => $label !== ''));
    }

    /**
     * @param list<array<string, mixed>> $errors
     */
    private static function onlyAlreadyExists(array $errors): bool
    {
        foreach ($errors as $error) {
            if (($error['code'] ?? null) !== 'already_exists') {
                return false;
            }
        }
        return $errors !== [];
    }
}
