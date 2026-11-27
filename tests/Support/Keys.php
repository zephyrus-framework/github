<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Support;

/**
 * Reads the key fixtures: an RSA key pair made for the tests, and keys GitHub would refuse.
 */
final class Keys
{
    public static function appPrivateKey(): string
    {
        return self::fixture('app-key.pem');
    }

    public static function appPublicKey(): string
    {
        return self::fixture('app-key.pub.pem');
    }

    public static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../Fixtures/' . $name);
    }
}
