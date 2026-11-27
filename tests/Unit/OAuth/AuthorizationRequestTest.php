<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\OAuth;

use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\OAuth\AuthorizationRequest;

final class AuthorizationRequestTest extends TestCase
{
    public function testTheVerifierIsMaskedWhenTheObjectIsDumped(): void
    {
        $request = new AuthorizationRequest('https://github.com/login/oauth/authorize?x=1', 'state-value', 'verifier-value');

        $dump = print_r($request, true);

        self::assertStringNotContainsString('verifier-value', $dump);
        self::assertStringContainsString('state-value', $dump);
    }

    public function testJsonEncodingMasksTheVerifier(): void
    {
        $request = new AuthorizationRequest('https://github.com/login/oauth/authorize?x=1', 'state-value', 'verifier-value');

        $json = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        self::assertSame('{"url":"https://github.com/login/oauth/authorize?x=1","state":"state-value","codeVerifier":"********"}', $json);
    }
}
