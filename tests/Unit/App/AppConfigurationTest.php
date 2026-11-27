<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\App;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zephyrus\GitHub\App\AppConfiguration;
use Zephyrus\GitHub\Exception\ConfigurationException;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;

final class AppConfigurationTest extends TestCase
{
    use CatchesThrowables;

    public function testAConfigurationIsBuiltFromAnArray(): void
    {
        $configuration = AppConfiguration::fromArray(['app_id' => '1234', 'private_key' => self::key(), 'slug' => 'example-app']);

        self::assertSame('1234', $configuration->appId);
        self::assertSame('example-app', $configuration->slug);
        self::assertSame(self::key(), $configuration->privateKey);
    }

    public function testAnIntegerAppIdIsRead(): void
    {
        $configuration = AppConfiguration::fromArray(['app_id' => 1234, 'private_key' => self::key()]);

        self::assertSame('1234', $configuration->appId);
        self::assertNull($configuration->slug);
    }

    public function testLiteralBackslashNSequencesAreReadAsNewlines(): void
    {
        $oneLine = str_replace("\n", '\n', trim(self::key()));

        $configuration = new AppConfiguration('1234', '  ' . $oneLine . '  ');

        self::assertSame(self::key(), $configuration->privateKey);
    }

    public function testAKeyWithoutFinalNewlineGetsOne(): void
    {
        $configuration = new AppConfiguration('1234', trim(self::key()));

        self::assertSame(self::key(), $configuration->privateKey);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('refusedArrays')]
    public function testARefusedArrayNamesTheKeyAndTheRule(array $values, string $message): void
    {
        $refusal = self::thrownBy(static fn () => AppConfiguration::fromArray($values));

        self::assertInstanceOf(ConfigurationException::class, $refusal);
        self::assertSame($message, $refusal->getMessage());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedArrays(): array
    {
        $key = self::key();

        return [
            'missing app_id' => [['private_key' => $key], 'The GitHub App configuration key "app_id" is required and cannot be empty.'],
            'empty app_id' => [['app_id' => '', 'private_key' => $key], 'The GitHub App configuration key "app_id" is required and cannot be empty.'],
            'app_id of the wrong type' => [['app_id' => 12.5, 'private_key' => $key], 'The GitHub App configuration key "app_id" must be a string or an integer.'],
            'app_id with whitespace' => [['app_id' => '12 34', 'private_key' => $key], 'The GitHub App configuration key "app_id" cannot contain whitespace.'],
            'missing private_key' => [['app_id' => '1'], 'The GitHub App configuration key "private_key" is required and cannot be empty.'],
            'blank private_key' => [['app_id' => '1', 'private_key' => " \n "], 'The GitHub App configuration key "private_key" is required and cannot be empty.'],
            'private_key of the wrong type' => [['app_id' => '1', 'private_key' => ['x']], 'The GitHub App configuration key "private_key" must be a string.'],
            'slug of the wrong type' => [['app_id' => '1', 'private_key' => $key, 'slug' => 5], 'The GitHub App configuration key "slug" must be a string.'],
            'slug with an uppercase letter' => [['app_id' => '1', 'private_key' => $key, 'slug' => 'Example'], 'The GitHub App configuration key "slug" must be made of lowercase letters, digits and hyphens.'],
            'empty slug' => [['app_id' => '1', 'private_key' => $key, 'slug' => ''], 'The GitHub App configuration key "slug" must be made of lowercase letters, digits and hyphens.'],
            'unknown key' => [['app_id' => '1', 'private_key' => $key, 'secret' => 'x'], 'Unknown GitHub App configuration key "secret": expected one of "app_id", "private_key", "slug".'],
            'unknown key with a line break' => [['app_id' => '1', 'private_key' => $key, "a\nForged: x" => 'x'], 'Unknown GitHub App configuration key "a Forged: x": expected one of "app_id", "private_key", "slug".'],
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
            'an elliptic curve key' => [self::fixture('ec-key.pem')],
            'an encrypted key' => [self::fixture('encrypted-key.pem')],
            'a truncated key' => [substr(self::key(), 0, 400)],
        ];
    }

    public function testADumpNeverShowsTheKey(): void
    {
        $configuration = new AppConfiguration('1234', self::key(), 'example-app');

        ob_start();
        var_dump($configuration);
        $dumped = (string) ob_get_clean() . print_r($configuration, true);

        self::assertStringContainsString('1234', $dumped);
        foreach (array_filter(explode("\n", self::key())) as $line) {
            self::assertStringNotContainsString($line, $dumped);
        }
    }

    public function testJsonEncodingMasksTheKey(): void
    {
        $json = json_encode(new AppConfiguration('1234', self::key(), 'example-app'), JSON_THROW_ON_ERROR);

        self::assertSame('{"appId":"1234","privateKey":"********","slug":"example-app"}', $json);
    }

    public static function key(): string
    {
        return self::fixture('app-key.pem');
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../Fixtures/' . $name);
    }
}
