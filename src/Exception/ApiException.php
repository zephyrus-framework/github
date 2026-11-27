<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * GitHub answered a request with a status of 400 or more.
 */
class ApiException extends GitHubException
{
    /**
     * @param string $path the request path, without host nor query
     * @param ?string $gitHubMessage the "message" field of GitHub's response, when present
     * @param list<array<string, mixed>> $errors the "errors" field of GitHub's response
     */
    public function __construct(
        string $method,
        string $path,
        private readonly int $statusCode,
        ?string $gitHubMessage = null,
        private readonly array $errors = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct(sprintf(
            'GitHub API request %s %s failed with status %d: %s.',
            $method,
            $path,
            $statusCode,
            $gitHubMessage ?? 'no message'
        ), $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * Returns GitHub's "errors" array (each entry usually carries "resource", "field" and "code").
     *
     * @return list<array<string, mixed>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
