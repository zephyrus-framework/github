<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use GuzzleHttp\ClientInterface;
use Psr\Clock\ClockInterface;
use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\GitHubClient;
use Zephyrus\GitHub\Http\Transport;
use Zephyrus\GitHub\State;
use Zephyrus\GitHub\Support\SystemClock;

/**
 * Authenticates as a GitHub App: the installation link, the installation lookup and the
 * installation tokens, cached per installation.
 */
final class AppClient implements \JsonSerializable
{
    private const int RENEWAL_MARGIN_SECONDS = 300;

    private readonly ClientInterface $http;
    private readonly ClockInterface $clock;
    private readonly Transport $transport;

    /** @var array<int, InstallationToken> */
    private array $tokens = [];

    /**
     * @param ?ClientInterface $http the Guzzle client to send through, a client with bounded timeouts when null
     * @param ?ClockInterface $clock the time source, the system clock (UTC) when null
     * @param ?string $userAgent the User-Agent header, "zephyrus-framework/github" when null
     * @param list<int> $installationRetryDelays milliseconds to wait before each retry of a 404 when
     *                                         getInstallation() awaits a fresh install
     * @throws \InvalidArgumentException when the User-Agent cannot travel in a header
     */
    public function __construct(
        private readonly AppConfiguration $configuration,
        ?ClientInterface $http = null,
        ?ClockInterface $clock = null,
        private readonly ?string $userAgent = null,
        private readonly array $installationRetryDelays = [500, 1500],
    ) {
        $this->http = $http ?? Transport::defaultClient();
        $this->clock = $clock ?? new SystemClock();
        $this->transport = new Transport($this->http, $userAgent);
    }

    /**
     * Returns a JWT authenticating as the App itself, valid for about 9 minutes.
     *
     * @throws GitHubException when the token cannot be signed
     */
    public function createJwt(): string
    {
        return Jwt::create($this->configuration, $this->clock->now());
    }

    /**
     * Builds the link that sends a user to install the App. GitHub sends the returned state back to the
     * setup URL only when the install started from this link: use it to restore your own context, not
     * as the ownership check. The "installation_id" that callback receives comes from the browser and
     * proves nothing: confirm with the user's own token that the user administers the installation's
     * account (GitHubClient::canAdminister($installation->account), or
     * GitHubClient::getUserInstallations() with a GitHub App user token) before linking it to anything.
     *
     * @param ?string $state a state of your own, a fresh one when null
     * @throws ConfigurationException when the configuration has no slug
     * @throws \InvalidArgumentException when the state is empty
     */
    public function createInstallationRequest(?string $state = null): InstallationRequest
    {
        if ($this->configuration->slug === null) {
            throw new ConfigurationException('The installation link needs the GitHub App slug: set the "slug" key of the App configuration.');
        }
        if ($state === '') {
            throw new \InvalidArgumentException('The installation state cannot be empty.');
        }
        $state ??= State::generate();
        return new InstallationRequest(
            sprintf('https://github.com/apps/%s/installations/new?state=%s', $this->configuration->slug, rawurlencode($state)),
            $state
        );
    }

    /**
     * Returns an installation of the App (GET /app/installations/{id}, App JWT). The App JWT reads every
     * installation of the App: an id received from the browser proves nothing until the user's own
     * token confirms it (GitHubClient::canAdminister($installation->account), or
     * GitHubClient::getUserInstallations() with a GitHub App user token). A 404 is retried only with
     * $awaitFreshInstall, twice (after 500 then 1500 ms): GitHub may not know an installation yet when
     * its setup redirect arrives.
     *
     * @throws \InvalidArgumentException when the id is not positive
     * @throws NotFoundException when GitHub knows no such installation of the App
     * @throws GitHubException
     */
    public function getInstallation(int $installationId, bool $awaitFreshInstall = false): Installation
    {
        $path = self::installationPath($installationId);
        $request = fn (): array => $this->transport->fetchObject('GET', $path, $this->createJwt());
        return Installation::fromArray($awaitFreshInstall ? $this->retryNotFound($request) : $request());
    }

    /**
     * Creates an installation token (POST /app/installations/{id}/access_tokens, App JWT), narrowed
     * to the given repositories and permissions when not empty. Never retried.
     *
     * @param list<string> $repositories repository names the token is limited to
     * @param array<string, string> $permissions permission levels the token is limited to ("contents" => "read")
     * @throws \InvalidArgumentException when the id is not positive
     * @throws GitHubException
     */
    public function createInstallationToken(int $installationId, array $repositories = [], array $permissions = []): InstallationToken
    {
        $path = self::installationPath($installationId) . '/access_tokens';
        $body = array_filter(['repositories' => $repositories, 'permissions' => $permissions], static fn (array $field): bool => $field !== []);
        return InstallationToken::fromArray($this->transport->fetchObject('POST', $path, $this->createJwt(), json: $body === [] ? null : $body));
    }

    /**
     * Returns the installation's token, created once and reused until it expires in less than 5
     * minutes. Never retried.
     *
     * @throws \InvalidArgumentException when the id is not positive
     * @throws GitHubException
     */
    public function getInstallationToken(int $installationId): InstallationToken
    {
        $token = $this->tokens[$installationId] ?? null;
        $renewAfter = $this->clock->now()->modify('+' . self::RENEWAL_MARGIN_SECONDS . ' seconds');
        if ($token === null || $token->expiresAt <= $renewAfter) {
            $token = $this->createInstallationToken($installationId);
            $this->tokens[$installationId] = $token;
        }
        return $token;
    }

    /**
     * Returns a client acting as the installation, with the token getInstallationToken() returns.
     *
     * @throws \InvalidArgumentException when the id is not positive
     * @throws GitHubException
     */
    public function forInstallation(int $installationId): GitHubClient
    {
        return new GitHubClient($this->getInstallationToken($installationId)->token, $this->http, $this->userAgent);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'configuration' => $this->configuration,
            'tokens' => array_map(static fn (): string => '********', $this->tokens),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    private static function installationPath(int $installationId): string
    {
        if ($installationId <= 0) {
            throw new \InvalidArgumentException('The installation id must be a positive integer.');
        }
        return '/app/installations/' . $installationId;
    }

    /**
     * @template T
     * @param callable(): T $request
     * @return T
     */
    private function retryNotFound(callable $request): mixed
    {
        foreach ($this->installationRetryDelays as $delay) {
            try {
                return $request();
            } catch (NotFoundException) {
                if ($delay > 0) {
                    usleep($delay * 1000);
                }
            }
        }
        return $request();
    }
}
