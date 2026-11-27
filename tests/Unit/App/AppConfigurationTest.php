<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\App;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\App\AppConfiguration;
use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\Keys;

final class AppConfigurationTest extends TestCase
{
    use CatchesThrowables;

    public function testAConfigurationIsBuiltFromAnArray(): void
    {
        $configuration = AppConfiguration::fromArray(['app_id' => '1234', 'private_key' => Keys::appPrivateKey(), 'slug' => 'example-app']);

        self::assertSame('1234', $configuration->appId);
        self::assertSame('example-app', $configuration->slug);
        self::assertSame(Keys::appPrivateKey(), $configuration->privateKey);
    }

    public function testEveryKeyIsAlsoReadInCamelCase(): void
    {
        $configuration = AppConfiguration::fromArray(['appId' => '1234', 'privateKey' => Keys::appPrivateKey(), 'slug' => 'example-app']);

        self::assertSame('1234', $configuration->appId);
        self::assertSame(Keys::appPrivateKey(), $configuration->privateKey);
        self::assertSame('example-app', $configuration->slug);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unsetSlugs(): array
    {
        return [
            'null, an unset variable in a YAML file' => [null],
            'false, getenv() on an unset variable' => [false],
        ];
    }

    #[DataProvider('unsetSlugs')]
    public function testAnUnsetSlugMeansNoSlug(mixed $slug): void
    {
        $configuration = AppConfiguration::fromArray(['app_id' => '1234', 'private_key' => Keys::appPrivateKey(), 'slug' => $slug]);

        self::assertNull($configuration->slug);
    }

    public function testAnIntegerAppIdIsRead(): void
    {
        $configuration = AppConfiguration::fromArray(['app_id' => 1234, 'private_key' => Keys::appPrivateKey()]);

        self::assertSame('1234', $configuration->appId);
        self::assertNull($configuration->slug);
    }

    public function testLiteralBackslashNSequencesAreReadAsNewlines(): void
    {
        $oneLine = str_replace("\n", '\n', trim(Keys::appPrivateKey()));

        $configuration = new AppConfiguration('1234', '  ' . $oneLine . '  ');

        self::assertSame(Keys::appPrivateKey(), $configuration->privateKey);
    }

    public function testAKeyWithoutFinalNewlineGetsOne(): void
    {
        $configuration = new AppConfiguration('1234', trim(Keys::appPrivateKey()));

        self::assertSame(Keys::appPrivateKey(), $configuration->privateKey);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('refusedArrays')]
    public function testARefusedArrayNamesTheKeyAndTheRule(array $values, string $message): void
    {
        $refusal = self::thrownBy(static fn () => AppConfiguration::fromArray($values));

        self::assertSame(ConfigurationException::class, $refusal::class);
        self::assertSame($message, $refusal->getMessage());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedArrays(): array
    {
        $key = Keys::appPrivateKey();
        $unknown = 'is unknown: expected app_id, private_key and slug, in snake_case or camelCase.';

        return [
            'missing app_id' => [['private_key' => $key], 'The GitHub App configuration key "app_id" is required.'],
            'unset app_id' => [['app_id' => null, 'private_key' => $key], 'The GitHub App configuration key "app_id" is not set: is its environment variable defined?'],
            'empty app_id' => [['app_id' => '', 'private_key' => $key], 'The GitHub App configuration key "app_id" must not be empty.'],
            'app_id of the wrong type' => [['app_id' => 12.5, 'private_key' => $key], 'The GitHub App configuration key "app_id" must be a string or an integer.'],
            'app_id with whitespace' => [['app_id' => '12 34', 'private_key' => $key], 'The GitHub App configuration key "app_id" must not contain whitespace.'],
            'missing private_key' => [['app_id' => '1'], 'The GitHub App configuration key "private_key" is required.'],
            'unset private_key' => [['app_id' => '1', 'privateKey' => false], 'The GitHub App configuration key "private_key" is not set: is its environment variable defined?'],
            'blank private_key' => [['app_id' => '1', 'private_key' => " \n "], 'The GitHub App configuration key "private_key" must not be empty.'],
            'private_key of the wrong type' => [['app_id' => '1', 'private_key' => ['x']], 'The GitHub App configuration key "private_key" must be a string.'],
            'private_key in both spellings' => [['app_id' => '1', 'private_key' => $key, 'privateKey' => $key], 'The GitHub App configuration key "private_key" is given twice, as "private_key" and "privateKey": keep one.'],
            'slug of the wrong type' => [['app_id' => '1', 'private_key' => $key, 'slug' => 5], 'The GitHub App configuration key "slug" must be a string.'],
            'slug with an uppercase letter' => [['app_id' => '1', 'private_key' => $key, 'slug' => 'Example'], 'The GitHub App configuration key "slug" must be made of lowercase letters, digits and hyphens.'],
            'empty slug' => [['app_id' => '1', 'private_key' => $key, 'slug' => ''], 'The GitHub App configuration key "slug" must be made of lowercase letters, digits and hyphens.'],
            'unknown key' => [['app_id' => '1', 'private_key' => $key, 'secret' => 'x'], 'The GitHub App configuration key "secret" ' . $unknown],
            'a key in another case' => [['App_Id' => '1', 'private_key' => $key], 'The GitHub App configuration key "App_Id" ' . $unknown],
            'unknown key with a line break' => [['app_id' => '1', 'private_key' => $key, "a\nForged: x" => 'x'], 'The GitHub App configuration key "a Forged: x" ' . $unknown],
        ];
    }

    #[DataProvider('refusedKeys')]
    public function testAnUnusableKeyIsRefusedWithoutQuotingIt(string $key): void
    {
        $refusal = self::thrownBy(static fn () => new AppConfiguration('1234', $key));

        self::assertInstanceOf(ConfigurationException::class, $refusal);
        self::assertSame('The GitHub App configuration key "private_key" must be an unencrypted RSA private key in PEM format.', $refusal->getMessage());
        foreach (array_filter(explode("\n", $key)) as $line) {
            self::assertStringNotContainsString($line, $refusal->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedKeys(): array
    {
        return [
            'not a key' => ['not a key'],
            'an elliptic curve key' => [Keys::fixture('ec-key.pem')],
            'an encrypted key' => [Keys::fixture('encrypted-key.pem')],
            'a truncated key' => [substr(Keys::appPrivateKey(), 0, 400)],
        ];
    }

    public function testADumpNeverShowsTheKey(): void
    {
        $configuration = new AppConfiguration('1234', Keys::appPrivateKey(), 'example-app');

        ob_start();
        var_dump($configuration);
        $dumped = (string) ob_get_clean() . print_r($configuration, true);

        self::assertStringContainsString('1234', $dumped);
        foreach (array_filter(explode("\n", Keys::appPrivateKey())) as $line) {
            self::assertStringNotContainsString($line, $dumped);
        }
    }

    public function testJsonEncodingMasksTheKey(): void
    {
        $json = json_encode(new AppConfiguration('1234', Keys::appPrivateKey(), 'example-app'), JSON_THROW_ON_ERROR);

        self::assertSame('{"appId":"1234","privateKey":"********","slug":"example-app"}', $json);
    }
}
