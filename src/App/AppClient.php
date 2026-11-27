<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use GuzzleHttp\ClientInterface;
use Psr\Clock\ClockInterface;
use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\GitHubClient;
use Zephyrus\GitHub\Http\SystemClock;
use Zephyrus\GitHub\Http\Transport;
use Zephyrus\GitHub\State;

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
     * @param list<int> $installationRetryDelays milliseconds to wait before each retry of a 404 on a fresh installation
     */
    public function __construct(
        private readonly AppConfiguration $configuration,
        ?ClientInterface $http = null,
        ?ClockInterface $clock = null,
        private readonly string $userAgent = Transport::DEFAULT_USER_AGENT,
        private readonly array $installationRetryDelays = [600, 1200, 2400],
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
     * Builds the link that sends a user to install the App. Keep the returned state (in the
     * session), then check it with State::verify() when the callback receives "installation_id".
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
     * Returns an installation of the App (GET /app/installations/{id}, App JWT).
     *
     * @throws \InvalidArgumentException when the id is not positive
     * @throws GitHubException
     */
    public function getInstallation(int $installationId): Installation
    {
        $path = self::installationPath($installationId);
        return Installation::fromArray($this->withRetry(
            fn (): array => $this->transport->fetchObject('GET', $path, $this->createJwt())
        ));
    }

    /**
     * Creates an installation token (POST /app/installations/{id}/access_tokens, App JWT), narrowed
     * to the given repositories and permissions when not empty.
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
        return InstallationToken::fromArray($this->withRetry(
            fn (): array => $this->transport->fetchObject('POST', $path, $this->createJwt(), json: $body === [] ? null : $body)
        ));
    }

    /**
     * Returns a client acting as the installation. Its token is created once and reused until it
     * expires in less than 5 minutes.
     *
     * @throws \InvalidArgumentException when the id is not positive
     * @throws GitHubException
     */
    public function forInstallation(int $installationId): GitHubClient
    {
        $token = $this->tokens[$installationId] ?? null;
        $renewAfter = $this->clock->now()->modify('+' . self::RENEWAL_MARGIN_SECONDS . ' seconds');
        if ($token === null || $token->expiresAt <= $renewAfter) {
            $token = $this->createInstallationToken($installationId);
            $this->tokens[$installationId] = $token;
        }
        return new GitHubClient($token->token, $this->http, $this->userAgent);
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
    private function withRetry(callable $request): mixed
    {
        // GitHub answers 404 for a second or two after an installation, which the callback reaches first.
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
