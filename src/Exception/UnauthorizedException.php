<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * GitHub answered 401: the token is missing, expired or revoked.
 */
final class UnauthorizedException extends ApiException
{
}
