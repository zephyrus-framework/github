<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Http;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Header;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Zephyrus\GitHub\Exception\ApiException;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\Exception\UnauthorizedException;
use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Support\ErrorText;

/**
 * Performs every HTTP call of the package against the GitHub REST API.
 *
 * @internal
 */
final readonly class Transport
{
    public const string API_URL = 'https://api.github.com';
    public const string API_VERSION = '2022-11-28';
    public const string DEFAULT_USER_AGENT = 'zephyrus-framework/github';
    public const string TOKEN_URL = 'https://github.com/login/oauth/access_token';

    private const int PAGE_SIZE = 100;
    private const int ERROR_BODY_LIMIT = 65536;

    private ClientInterface $http;
    private string $userAgent;

    /**
     * @param ?ClientInterface $http the Guzzle client to send through, the default client when null
     * @param ?string $userAgent the User-Agent header, the package name when null
     */
    public function __construct(?ClientInterface $http = null, ?string $userAgent = null)
    {
        $userAgent ??= self::DEFAULT_USER_AGENT;
        if (trim($userAgent) === '' || preg_match('/[\x00-\x1f\x7f]/', $userAgent) === 1) {
            throw new \InvalidArgumentException('The User-Agent must be a non-empty string without control characters.');
        }
        $this->userAgent = $userAgent;
        $this->http = $http ?? self::defaultClient();
    }

    /**
     * Builds the client used when none is injected: bounded timeouts, at most 5 redirects, https only.
     */
    public static function defaultClient(): ClientInterface
    {
        return new Client([
            'timeout' => 15,
            'connect_timeout' => 5,
            'http_errors' => false,
            'allow_redirects' => ['max' => 5, 'protocols' => ['https']],
        ]);
    }

    /**
     * Refuses a token that cannot travel in an Authorization header.
     *
     * @throws \InvalidArgumentException
     */
    public static function assertToken(#[\SensitiveParameter] string $token): void
    {
        if (preg_match('/^[\x21-\x7e]+\z/', $token) !== 1) {
            throw new \InvalidArgumentException('A GitHub token must be a non-empty string of visible ASCII characters.');
        }
    }

    /**
     * Sends one API request and returns its 2xx response.
     *
     * @param string $path the API path, starting with "/"
     * @param array<string, scalar> $query
     * @param ?array<array-key, mixed> $json the body, sent as JSON when not null
     * @throws ApiException when GitHub answers 400 or more
     * @throws UnexpectedResponseException when GitHub answers neither 2xx nor an error
     * @throws GitHubException when the request cannot be sent
     */
    public function send(
        string $method,
        string $path,
        #[\SensitiveParameter] ?string $token,
        array $query = [],
        #[\SensitiveParameter] ?array $json = null,
    ): ResponseInterface {
        $options = $json === null ? [] : ['json' => $json];
        return $this->dispatch($method, $this->apiUrl($path, $query), $token, $options);
    }

    /**
     * Sends one API request and returns its decoded body: a JSON object or array, or null when the
     * body is empty.
     *
     * @param string $path the API path, starting with "/"
     * @param array<string, scalar> $query
     * @param ?array<array-key, mixed> $json the body, sent as JSON when not null
     * @return ?array<array-key, mixed>
     * @throws GitHubException
     */
    public function fetchJson(
        string $method,
        string $path,
        #[\SensitiveParameter] ?string $token,
        array $query = [],
        #[\SensitiveParameter] ?array $json = null,
    ): ?array {
        $response = $this->send($method, $path, $token, $query, $json);
        if (trim((string) $response->getBody()) === '') {
            return null;
        }
        $body = self::decode($method, $path, $response);
        if (!is_array($body)) {
            throw new UnexpectedResponseException(sprintf('GitHub API request %s %s returned a body that is neither a JSON object nor a JSON array.', $method, $path));
        }
        return $body;
    }

    /**
     * Sends one API request and returns its body, which must be a JSON object.
     *
     * @param string $path the API path, starting with "/"
     * @param array<string, scalar> $query
     * @param ?array<string, mixed> $json the body, sent as JSON when not null
     * @return array<string, mixed>
     * @throws GitHubException
     */
    public function fetchObject(
        string $method,
        string $path,
        #[\SensitiveParameter] ?string $token,
        array $query = [],
        ?array $json = null,
    ): array {
        $response = $this->send($method, $path, $token, $query, $json);
        $body = self::decode($method, $path, $response);
        if (!is_array($body) || ($body !== [] && array_is_list($body))) {
            throw new UnexpectedResponseException(sprintf('GitHub API request %s %s returned a body that is not a JSON object.', $method, $path));
        }
        /** @var array<string, mixed> $body */
        return $body;
    }

    /**
     * GETs every page of a list endpoint, 100 items a page, following the Link rel="next" header.
     *
     * @param string $path the API path, starting with "/"
     * @param array<string, scalar> $query
     * @param ?string $itemsKey the key holding the items when the endpoint wraps them in an object
     * @return list<array<string, mixed>>
     * @throws GitHubException
     */
    public function fetchList(
        string $path,
        #[\SensitiveParameter] ?string $token,
        array $query = [],
        ?string $itemsKey = null,
    ): array {
        $url = $this->apiUrl($path, $query + ['per_page' => self::PAGE_SIZE]);
        $visited = [];
        $items = [];
        while ($url !== null) {
            $visited[$url] = true;
            $response = $this->dispatch('GET', $url, $token);
            foreach (self::listItems($path, self::decode('GET', $path, $response), $itemsKey) as $item) {
                $items[] = $item;
            }
            $url = self::nextPage($path, $response);
            if ($url !== null && isset($visited[$url])) {
                throw new UnexpectedResponseException(sprintf('GitHub API request GET %s returned a next page link already visited.', $path));
            }
        }
        return $items;
    }

    /**
     * GETs an API path into a file: the body lands in a temporary file beside the target and is renamed
     * onto it only after a 2xx response. An existing target file is replaced; the file is readable and
     * writable by its owner only (0600).
     *
     * @param string $path the API path, starting with "/"
     * @throws \InvalidArgumentException when the target directory does not exist or is not writable
     * @throws GitHubException
     */
    public function download(string $path, #[\SensitiveParameter] ?string $token, string $targetFile): void
    {
        $url = $this->apiUrl($path);
        $directory = dirname($targetFile);
        if (is_dir($targetFile)) {
            throw new \InvalidArgumentException('The download target must be a file path, not a directory.');
        }
        if (!is_dir($directory)) {
            throw new \InvalidArgumentException('The directory of the download target must exist and be writable.');
        }

        $temporary = self::createTemporaryFile($directory);
        $handle = null;
        $moved = false;
        try {
            $handle = self::openTemporaryFile($path, $temporary);
            // Written through the handle: reopening the path would follow a symlink swapped in meanwhile.
            $this->dispatch('GET', $url, $token, ['sink' => $handle])->getBody()->close();
            self::close($handle);
            $moved = @rename($temporary, $targetFile);
            if (!$moved) {
                throw new GitHubException(sprintf('GitHub API request GET %s failed: the download could not be moved onto its target.', $path));
            }
        } finally {
            self::close($handle);
            if (!$moved && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * Creates an empty file in the directory, readable and writable by its owner only from the start.
     *
     * @throws \InvalidArgumentException when the directory is not writable
     */
    private static function createTemporaryFile(string $directory): string
    {
        $temporary = @tempnam($directory, '.download-');
        // tempnam() falls back to the system's temporary directory when it cannot write in this one.
        if ($temporary !== false && dirname($temporary) !== realpath($directory)) {
            unlink($temporary);
            $temporary = false;
        }
        if ($temporary === false) {
            throw new \InvalidArgumentException('The directory of the download target must exist and be writable.');
        }
        return $temporary;
    }

    /**
     * Opens the temporary file without creating or truncating it, and refuses it unless its path still
     * names the file opened.
     *
     * @return resource
     * @throws GitHubException
     */
    private static function openTemporaryFile(string $path, string $temporary): mixed
    {
        // Readable too: on an error status, curl hands the sink back as the body the error is read from.
        $handle = @fopen($temporary, 'r+b');
        if ($handle === false) {
            throw new GitHubException(sprintf('GitHub API request GET %s failed: the temporary file could not be opened.', $path));
        }
        clearstatcache(true, $temporary);
        $opened = fstat($handle);
        $named = @lstat($temporary);
        if ($opened === false || $named === false || is_link($temporary) || $opened['dev'] !== $named['dev'] || $opened['ino'] !== $named['ino']) {
            fclose($handle);
            throw new GitHubException(sprintf('GitHub API request GET %s failed: the temporary file was replaced before it could be written.', $path));
        }
        return $handle;
    }

    /**
     * Closes a sink handle unless it was never opened or Guzzle already closed it, as it does when the
     * response body closes.
     *
     * @param resource|closed-resource|null $handle
     */
    private static function close(mixed $handle): void
    {
        if (is_resource($handle)) {
            fclose($handle);
        }
    }

    /**
     * Posts form fields to the OAuth token endpoint, the only URL this method can reach, and returns
     * the status with the decoded JSON body (empty when the body is not a JSON object). Redirects are
     * not followed: the fields carry the client secret.
     *
     * @param array<string, string> $fields
     * @return array{status: int, body: array<string, mixed>}
     * @throws GitHubException when the request cannot be sent
     */
    public function postTokenForm(#[\SensitiveParameter] array $fields): array
    {
        $options = [
            'headers' => ['Accept' => 'application/json', 'User-Agent' => $this->userAgent],
            'form_params' => $fields,
            'http_errors' => false,
            'allow_redirects' => false,
        ];
        $path = self::pathOf(self::TOKEN_URL);
        try {
            $response = $this->http->request('POST', self::TOKEN_URL, $options);
        } catch (GuzzleException $e) {
            throw new GitHubException(self::transportFailure('POST', $path, $e));
        }
        try {
            $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $body = [];
        }
        $isObject = is_array($body) && ($body === [] || !array_is_list($body));
        /** @var array<string, mixed> $object */
        $object = $isObject ? $body : [];
        return ['status' => $response->getStatusCode(), 'body' => $object];
    }

    /**
     * @param array<string, mixed> $options
     * @throws GitHubException
     */
    private function dispatch(
        string $method,
        string $url,
        #[\SensitiveParameter] ?string $token,
        #[\SensitiveParameter] array $options = [],
    ): ResponseInterface {
        $path = self::pathOf($url);
        // A trace shows a parameter's current value: the headers must never be written into $options.
        $requestOptions = ['headers' => $this->headers($token), 'http_errors' => false] + $options;
        try {
            $response = $this->http->request($method, $url, $requestOptions);
        } catch (RequestException $e) {
            $response = $e->getResponse();
            if ($response === null || $response->getStatusCode() < 400) {
                throw new GitHubException(self::transportFailure($method, $path, $e));
            }
        } catch (GuzzleException $e) {
            throw new GitHubException(self::transportFailure($method, $path, $e));
        }

        $status = $response->getStatusCode();
        if ($status >= 400) {
            throw self::apiFailure($method, $path, $response);
        }
        if ($status < 200 || $status > 299) {
            throw new UnexpectedResponseException(sprintf('GitHub API request %s %s answered with unexpected status %d.', $method, $path, $status));
        }
        return $response;
    }

    /**
     * @return array<string, string>
     */
    private function headers(#[\SensitiveParameter] ?string $token): array
    {
        $headers = [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => self::API_VERSION,
            'User-Agent' => $this->userAgent,
        ];
        if ($token !== null) {
            self::assertToken($token);
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        return $headers;
    }

    /**
     * @param array<string, scalar> $query
     */
    private function apiUrl(string $path, array $query = []): string
    {
        // Without the leading slash, the path would extend the host name.
        if (!str_starts_with($path, '/')) {
            throw new \InvalidArgumentException('An API path must start with "/".');
        }
        $url = self::API_URL . $path;
        if ($query === []) {
            return $url;
        }
        // GitHub documents "true" and "false"; http_build_query() would send 1 and 0.
        $query = array_map(static fn (mixed $value): mixed => is_bool($value) ? ($value ? 'true' : 'false') : $value, $query);
        return $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function pathOf(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        return is_string($path) && $path !== '' ? $path : '/';
    }

    /**
     * @throws UnexpectedResponseException
     */
    private static function decode(string $method, string $path, ResponseInterface $response): mixed
    {
        try {
            return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            // Not chained: the json_decode() frame of its trace holds the body, which may carry a token.
            throw new UnexpectedResponseException(sprintf('GitHub API request %s %s returned invalid JSON: %s.', $method, $path, $e->getMessage()));
        }
    }

    /**
     * @return list<array<string, mixed>>
     * @throws UnexpectedResponseException
     */
    private static function listItems(string $path, mixed $body, ?string $itemsKey): array
    {
        if ($itemsKey !== null) {
            $body = is_array($body) ? $body[$itemsKey] ?? null : null;
        }
        if (!is_array($body) || !array_is_list($body)) {
            $shape = $itemsKey === null ? 'a JSON array' : sprintf('an object holding a JSON array under "%s"', $itemsKey);
            throw new UnexpectedResponseException(sprintf('GitHub API request GET %s returned a body that is not %s.', $path, $shape));
        }
        foreach ($body as $item) {
            if (!is_array($item)) {
                throw new UnexpectedResponseException(sprintf('GitHub API request GET %s returned a list item that is not a JSON object.', $path));
            }
        }
        /** @var list<array<string, mixed>> $body */
        return $body;
    }

    /**
     * @throws UnexpectedResponseException when the next page leaves the API host
     */
    private static function nextPage(string $path, ResponseInterface $response): ?string
    {
        foreach (Header::parse($response->getHeader('Link')) as $link) {
            if (($link['rel'] ?? null) !== 'next' || !isset($link[0])) {
                continue;
            }
            $next = trim($link[0], '<>');
            // The token rides on every page: it must never be sent anywhere but the API host.
            if (!str_starts_with($next, self::API_URL . '/')) {
                throw new UnexpectedResponseException(sprintf('GitHub API request GET %s returned a next page link outside %s.', $path, self::API_URL));
            }
            return $next;
        }
        return null;
    }

    /**
     * Describes a Guzzle failure without chaining it: its request and its trace hold the headers and the
     * form fields. The caller throws, so this frame and its argument never reach a trace.
     */
    private static function transportFailure(string $method, string $path, GuzzleException $e): string
    {
        // A URL in the reason may carry a query string: keep its scheme, host and path only.
        $reason = preg_replace('~(https?://[^\s?#]+)[?#]\S*~i', '$1', $e->getMessage()) ?? '';
        $reason = self::sentence($reason) ?? 'no reason given';
        $class = new \ReflectionClass($e)->getShortName();
        return sprintf('GitHub API request %s %s failed (%s): %s.', $method, $path, $class, $reason);
    }

    private static function apiFailure(string $method, string $path, ResponseInterface $response): ApiException
    {
        $payload = self::errorPayload($response);
        $message = is_string($payload['message'] ?? null) ? self::sentence($payload['message']) : null;
        $errors = [];
        foreach (is_array($payload['errors'] ?? null) ? $payload['errors'] : [] as $error) {
            if (is_array($error)) {
                $errors[] = $error;
            } elseif (is_string($error)) {
                $errors[] = ['message' => $error];
            }
        }
        /** @var list<array<string, mixed>> $errors */
        $status = $response->getStatusCode();
        return match ($status) {
            401 => new UnauthorizedException($method, $path, $status, $message, $errors),
            404 => new NotFoundException($method, $path, $status, $message, $errors),
            default => new ApiException($method, $path, $status, $message, $errors),
        };
    }

    /**
     * @return array<mixed>
     */
    private static function errorPayload(ResponseInterface $response): array
    {
        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $raw = Utils::copyToString($body, self::ERROR_BODY_LIMIT);
        $body->close();
        try {
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        return is_array($payload) ? $payload : [];
    }

    /**
     * Cleans outside text for a message that ends with its own full stop.
     */
    private static function sentence(string $text): ?string
    {
        $text = rtrim(ErrorText::clean($text), '. ');
        return $text === '' ? null : $text;
    }
}
