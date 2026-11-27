<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\OAuth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\OAuth\OAuthConfiguration;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\RecordsTraceArguments;

final class OAuthConfigurationTest extends TestCase
{
    use CatchesThrowables;
    use RecordsTraceArguments;

    private const string URI = 'https://app.example.com/github/callback';

    public function testItIsBuiltFromTheThreeKeys(): void
    {
        $configuration = OAuthConfiguration::fromArray([
            'client_id' => 'Iv1.example',
            'client_secret' => 's3cret',
            'redirect_uri' => self::URI,
        ]);

        self::assertSame('Iv1.example', $configuration->clientId);
        self::assertSame('s3cret', $configuration->clientSecret);
        self::assertSame(self::URI, $configuration->redirectUri);
    }

    public function testEveryKeyIsAlsoReadInCamelCase(): void
    {
        $configuration = OAuthConfiguration::fromArray(['clientId' => 'Iv1.example', 'clientSecret' => 's3cret', 'redirectUri' => self::URI]);

        self::assertSame('Iv1.example', $configuration->clientId);
        self::assertSame('s3cret', $configuration->clientSecret);
        self::assertSame(self::URI, $configuration->redirectUri);
    }

    /**
     * @return array<string, array{array<mixed>, string}>
     */
    public static function refusedArrays(): array
    {
        $valid = ['client_id' => 'id', 'client_secret' => 'secret', 'redirect_uri' => self::URI];
        return [
            'missing client id' => [array_diff_key($valid, ['client_id' => 0]), 'The GitHub OAuth configuration key "client_id" is required.'],
            'missing secret' => [array_diff_key($valid, ['client_secret' => 0]), 'The GitHub OAuth configuration key "client_secret" is required.'],
            'missing redirect uri' => [array_diff_key($valid, ['redirect_uri' => 0]), 'The GitHub OAuth configuration key "redirect_uri" is required.'],
            'empty client id' => [['client_id' => ''] + $valid, 'The GitHub OAuth configuration key "client_id" must not be empty.'],
            'blank secret' => [['client_secret' => '  '] + $valid, 'The GitHub OAuth configuration key "client_secret" must not be empty.'],
            'non-string secret' => [['client_secret' => 12345] + $valid, 'The GitHub OAuth configuration key "client_secret" must be a string.'],
            'client id unset in a YAML file' => [['client_id' => null] + $valid, 'The GitHub OAuth configuration key "client_id" is not set: is its environment variable defined?'],
            'secret unset for getenv()' => [['clientSecret' => false] + array_diff_key($valid, ['client_secret' => 0]), 'The GitHub OAuth configuration key "client_secret" is not set: is its environment variable defined?'],
            'client id in both spellings' => [['clientId' => 'id'] + $valid, 'The GitHub OAuth configuration key "client_id" is given twice, as "clientId" and "client_id": keep one.'],
            'relative callback key' => [$valid + ['callback' => '/github/callback'], 'The GitHub OAuth configuration key "callback" is unknown: expected client_id, client_secret and redirect_uri, in snake_case or camelCase.'],
        ];
    }

    /**
     * @param array<mixed> $values
     */
    #[DataProvider('refusedArrays')]
    public function testAnInvalidArrayIsRefusedWithTheKeyAndTheRule(array $values, string $message): void
    {
        $refusal = self::thrownBy(static fn () => OAuthConfiguration::fromArray($values));

        self::assertSame(ConfigurationException::class, $refusal::class);
        self::assertSame($message, $refusal->getMessage());
    }

    public function testARefusedArrayKeepsTheSecretOutOfItsTraceArguments(): void
    {
        $values = ['client_id' => 'id', 'client_secret' => 'secret-value-from-the-environment', 'redirect_uri' => self::URI, 'callback' => '/'];

        // Caught here, not in a closure: the closure's captured array would put the secret in the trace.
        try {
            OAuthConfiguration::fromArray($values);
        } catch (ConfigurationException $refusal) {
            self::assertStringNotContainsString('secret-value-from-the-environment', self::traceOf($refusal));
            return;
        }
        self::fail('expected a refusal');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedRedirectUris(): array
    {
        $absolute = 'The GitHub OAuth configuration key "redirect_uri" must be an absolute URL such as https://app.example.com/github/callback.';
        return [
            'relative path' => ['/github/callback', $absolute],
            'no scheme' => ['app.example.com/callback', $absolute],
            'empty' => ['', $absolute],
            'with a space' => ['https://app.example.com/call back', $absolute],
            'fragment' => [self::URI . '#top', 'The GitHub OAuth configuration key "redirect_uri" must not contain a fragment.'],
            'empty fragment' => [self::URI . '#', 'The GitHub OAuth configuration key "redirect_uri" must not contain a fragment.'],
            'user info' => ['https://user:pass@app.example.com/callback', 'The GitHub OAuth configuration key "redirect_uri" must not contain user information.'],
            'user only' => ['https://user@app.example.com/callback', 'The GitHub OAuth configuration key "redirect_uri" must not contain user information.'],
            'plain http on a real host' => ['http://app.example.com/callback', 'The GitHub OAuth configuration key "redirect_uri" must use https (http is accepted only for localhost, 127.0.0.1 and [::1]).'],
            'another scheme' => ['ftp://localhost/callback', 'The GitHub OAuth configuration key "redirect_uri" must use https (http is accepted only for localhost, 127.0.0.1 and [::1]).'],
            'host that only starts with localhost' => ['http://localhost.example.com/callback', 'The GitHub OAuth configuration key "redirect_uri" must use https (http is accepted only for localhost, 127.0.0.1 and [::1]).'],
        ];
    }

    #[DataProvider('refusedRedirectUris')]
    public function testAnUnsafeRedirectUriIsRefused(string $uri, string $message): void
    {
        $refusal = self::thrownBy(static fn () => new OAuthConfiguration('id', 'secret', $uri));

        self::assertSame(ConfigurationException::class, $refusal::class);
        self::assertSame($message, $refusal->getMessage());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function acceptedRedirectUris(): array
    {
        return [
            'https' => [self::URI],
            'https with a port and a query' => ['https://app.example.com:8443/callback?from=github'],
            'http on localhost' => ['http://localhost:8000/callback'],
            'http on the IPv4 loopback' => ['http://127.0.0.1:8000/callback'],
            'http on the IPv6 loopback' => ['http://[::1]:8000/callback'],
        ];
    }

    #[DataProvider('acceptedRedirectUris')]
    public function testASafeRedirectUriIsAccepted(string $uri): void
    {
        self::assertSame($uri, new OAuthConfiguration('id', 'secret', $uri)->redirectUri);
    }

    public function testTheSecretIsMaskedWhenTheObjectIsDumped(): void
    {
        $dump = print_r(new OAuthConfiguration('Iv1.example', 'dump-me-not', self::URI), true);

        self::assertStringNotContainsString('dump-me-not', $dump);
        self::assertStringContainsString('Iv1.example', $dump);
    }

    public function testJsonEncodingMasksTheSecret(): void
    {
        $json = json_encode(new OAuthConfiguration('Iv1.example', 'dump-me-not', self::URI), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        self::assertSame('{"clientId":"Iv1.example","clientSecret":"********","redirectUri":"' . self::URI . '"}', $json);
    }
}
