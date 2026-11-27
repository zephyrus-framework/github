<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Model;

use Zephyrus\GitHub\Exception\UnexpectedResponseException;
use Zephyrus\GitHub\Support\ErrorText;

/**
 * Reads typed fields out of a decoded GitHub JSON object, refusing missing or mistyped ones.
 *
 * @internal
 */
final readonly class Payload
{
    private const string DATE_FORMAT = '!Y-m-d\TH:i:sP';

    /**
     * @param string $model what is being built, named by every refusal: a class (by its short name) or a description
     * @param array<mixed> $values
     */
    public function __construct(private string $model, private array $values, private string $prefix = '')
    {
    }

    /**
     * Returns a reader over a nested object, whose refusals name the field as "parent.child".
     */
    public function nested(string $field): self
    {
        return new self($this->model, $this->object($field), $this->prefix . $field . '.');
    }

    public function int(string $field): int
    {
        $value = $this->values[$field] ?? null;
        return is_int($value) ? $value : throw $this->missing($field, 'an integer');
    }

    public function string(string $field): string
    {
        $value = $this->values[$field] ?? null;
        return is_string($value) ? $value : throw $this->missing($field, 'a string');
    }

    public function nonEmptyString(string $field): string
    {
        $value = $this->values[$field] ?? null;
        return is_string($value) && $value !== '' ? $value : throw $this->missing($field, 'a non-empty string');
    }

    public function bool(string $field): bool
    {
        $value = $this->values[$field] ?? null;
        return is_bool($value) ? $value : throw $this->missing($field, 'a boolean');
    }

    public function date(string $field): \DateTimeImmutable
    {
        return $this->parseDate($this->values[$field] ?? null) ?? throw $this->missing($field, 'an ISO 8601 date');
    }

    /**
     * @return array<string, mixed>
     */
    public function object(string $field): array
    {
        $value = $this->values[$field] ?? null;
        return self::isObject($value) ? $value : throw $this->missing($field, 'an object');
    }

    /**
     * Returns an object whose every value is a string, such as a permission map ("contents" => "read").
     *
     * @return array<string, string>
     */
    public function stringMap(string $field): array
    {
        $map = [];
        foreach ($this->object($field) as $key => $value) {
            $map[(string) $key] = is_string($value) ? $value : throw $this->missing($field . '.' . ErrorText::clean((string) $key), 'a string');
        }
        return $map;
    }

    public function optionalInt(string $field): ?int
    {
        $value = $this->values[$field] ?? null;
        return $value === null || is_int($value) ? $value : throw $this->mistyped($field, 'an integer');
    }

    public function optionalString(string $field): ?string
    {
        $value = $this->values[$field] ?? null;
        return $value === null || is_string($value) ? $value : throw $this->mistyped($field, 'a string');
    }

    public function optionalBool(string $field): ?bool
    {
        $value = $this->values[$field] ?? null;
        return $value === null || is_bool($value) ? $value : throw $this->mistyped($field, 'a boolean');
    }

    public function optionalDate(string $field): ?\DateTimeImmutable
    {
        $value = $this->values[$field] ?? null;
        return $value === null ? null : $this->parseDate($value) ?? throw $this->mistyped($field, 'an ISO 8601 date');
    }

    /**
     * @return ?array<string, mixed>
     */
    public function optionalObject(string $field): ?array
    {
        $value = $this->values[$field] ?? null;
        return $value === null || self::isObject($value) ? $value : throw $this->mistyped($field, 'an object');
    }

    /**
     * @phpstan-assert-if-true array<string, mixed> $value
     */
    private static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    private function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $value);
        return $date === false || \DateTimeImmutable::getLastErrors() !== false ? null : $date;
    }

    private function missing(string $field, string $type): UnexpectedResponseException
    {
        return new UnexpectedResponseException(sprintf('Cannot build %s: field "%s%s" is missing or is not %s.', $this->shortModel(), $this->prefix, $field, $type));
    }

    private function mistyped(string $field, string $type): UnexpectedResponseException
    {
        return new UnexpectedResponseException(sprintf('Cannot build %s: field "%s%s" is neither null nor %s.', $this->shortModel(), $this->prefix, $field, $type));
    }

    private function shortModel(): string
    {
        $separator = strrpos($this->model, '\\');
        return $separator === false ? $this->model : substr($this->model, $separator + 1);
    }
}
