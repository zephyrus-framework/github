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
}
