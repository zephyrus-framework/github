<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Support;

use Zephyrus\GitHub\Exception\ConfigurationException;

/**
 * Reads a configuration array whose keys may each be spelled in snake_case or camelCase.
 *
 * @internal
 */
final readonly class ConfigurationArray
{
    /**
     * @param array<string, mixed> $values keyed by their snake_case name
     */
    private function __construct(
        private string $subject,
        #[\SensitiveParameter] private array $values,
    ) {
    }

    /**
     * @param string $subject what the refusals name, such as "GitHub OAuth"
     * @param array<array-key, mixed> $values
     * @param list<string> $keys the snake_case keys accepted
     * @throws ConfigurationException when a key is unknown or given in both spellings
     */
    public static function read(string $subject, #[\SensitiveParameter] array $values, array $keys): self
    {
        $spellings = [];
        foreach ($keys as $key) {
            $spellings[$key] = $key;
            $spellings[lcfirst(str_replace('_', '', ucwords($key, '_')))] = $key;
        }
        $read = [];
        $given = [];
        foreach ($values as $name => $value) {
            $key = $spellings[$name] ?? null;
            if ($key === null) {
                throw new ConfigurationException(sprintf(
                    'The %s configuration key "%s" is unknown: expected %s, in snake_case or camelCase.',
                    $subject,
                    ErrorText::clean((string) $name),
                    self::enumerate($keys),
                ));
            }
            if (isset($given[$key])) {
                throw new ConfigurationException(sprintf('The %s configuration key "%s" is given twice, as "%s" and "%s": keep one.', $subject, $key, $given[$key], $name));
            }
            $read[$key] = $value;
            $given[$key] = (string) $name;
        }
        return new self($subject, $read);
    }

    /**
     * Returns a required string value.
     *
     * @throws ConfigurationException when the key is missing, unset (null or false) or not a string
     */
    public function string(string $key, bool $acceptInteger = false): string
    {
        if (!array_key_exists($key, $this->values)) {
            throw new ConfigurationException(sprintf('The %s configuration key "%s" is required.', $this->subject, $key));
        }
        return $this->optionalString($key, $acceptInteger)
            ?? throw new ConfigurationException(sprintf('The %s configuration key "%s" is not set: is its environment variable defined?', $this->subject, $key));
    }

    /**
     * Returns an optional string value, null when the key is missing or unset (null or false).
     *
     * @throws ConfigurationException when the value is not a string
     */
    public function optionalString(string $key, bool $acceptInteger = false): ?string
    {
        $value = $this->values[$key] ?? null;
        if ($value === null || $value === false) {
            return null;
        }
        if ($acceptInteger && is_int($value)) {
            return (string) $value;
        }
        if (!is_string($value)) {
            throw new ConfigurationException(sprintf(
                'The %s configuration key "%s" must be %s.',
                $this->subject,
                $key,
                $acceptInteger ? 'a string or an integer' : 'a string',
            ));
        }
        return $value;
    }

    /**
     * @param list<string> $keys
     */
    private static function enumerate(array $keys): string
    {
        $last = array_pop($keys);
        return $keys === [] ? (string) $last : implode(', ', $keys) . ' and ' . $last;
    }
}
