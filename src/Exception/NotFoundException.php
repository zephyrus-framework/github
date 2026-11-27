<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Exception;

/**
 * GitHub answered 404: the resource does not exist or the token cannot see it.
 */
final class NotFoundException extends ApiException
{
}
