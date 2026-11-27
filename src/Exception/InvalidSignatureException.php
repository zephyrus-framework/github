<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * A webhook delivery carries no signature, a malformed one, or one that does not match its payload.
 */
final class InvalidSignatureException extends GitHubException
{
}
