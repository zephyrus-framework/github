<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\OAuth;

/**
 * What the application keeps and sends to start a sign-in: redirect the user to the URL, store the
 * state and the code verifier in the session, and check them when GitHub calls back.
 */
final readonly class AuthorizationRequest implements \JsonSerializable
{
    public function __construct(
        public string $url,
        public string $state,
        #[\SensitiveParameter] public string $codeVerifier,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['url' => $this->url, 'state' => $this->state, 'codeVerifier' => '********'];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
}
