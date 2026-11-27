<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Model\Payload;

/**
 * Reads a permission map ("contents": "read") out of an installation payload.
 *
 * @internal
 */
final class Permissions
{
    private function __construct()
    {
    }

    /**
     * @param class-string $model
     * @return array<string, string>
     * @throws UnexpectedResponseException when the map is missing or holds a non-string level
     */
    public static function read(string $model, Payload $payload): array
    {
        $permissions = [];
        foreach ($payload->object('permissions') as $name => $level) {
            if (!is_string($level)) {
                throw new UnexpectedResponseException(sprintf(
                    'Cannot build %s: field "permissions.%s" is missing or is not a string.',
                    substr(strrchr($model, '\\') ?: $model, 1),
                    $name
                ));
            }
            $permissions[(string) $name] = $level;
        }
        return $permissions;
    }
}
