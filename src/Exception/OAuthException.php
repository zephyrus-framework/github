<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * GitHub refused an OAuth authorization or token request.
 */
class OAuthException extends GitHubException
{
    /**
     * @param string $error GitHub's error code, such as "bad_verification_code"
     */
    public function __construct(string $message, private readonly string $error, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Returns GitHub's error code ("http_<status>" when GitHub gave none).
     */
    public function getError(): string
    {
        return $this->error;
    }
}
