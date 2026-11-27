<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\App;

/**
 * The link that sends a user to install the App, with the state GitHub sends back to the setup URL
 * when the install starts from this link: context to restore, not an ownership check.
 */
final readonly class InstallationRequest
{
    public function __construct(
        public string $url,
        public string $state,
    ) {
    }
}
