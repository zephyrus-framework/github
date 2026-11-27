<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

/**
 * The link that sends a user to install the App, with the state to keep and verify at the callback.
 */
final readonly class InstallationRequest
{
    public function __construct(
        public string $url,
        #[\SensitiveParameter] public string $state,
    ) {
    }
}
