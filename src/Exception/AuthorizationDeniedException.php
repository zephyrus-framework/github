<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * The user declined the authorization on GitHub: the callback came back with error=access_denied.
 */
final class AuthorizationDeniedException extends OAuthException
{
}
