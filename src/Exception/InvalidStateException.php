<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * The state returned to a callback is missing or does not match the one issued before the redirect.
 */
final class InvalidStateException extends GitHubException
{
}
