<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * GitHub answered with a body this package cannot use: invalid JSON, a wrong shape, a missing field
 * or a pagination link leaving the API host.
 */
final class UnexpectedResponseException extends GitHubException
{
}
