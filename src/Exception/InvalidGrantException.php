<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * The authorization code or the refresh token is expired, already used or wrong: the user must sign in again.
 */
final class InvalidGrantException extends OAuthException
{
}
