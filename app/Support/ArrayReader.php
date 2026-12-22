<?php

declare(strict_types=1);

namespace App\Support;

use BackedEnum;
use UnexpectedValueException;

/**
 * Typed reads from decoded JSON. A value that is missing or has the wrong type throws
 * instead of being cast silently.
 */
final readonly class ArrayReader
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public function __construct(private array $data, private string $path = '') {}

    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) ? $value : $this->fail($key, 'a string');
    }

    /** JSON schema counts 30.0 as an integer, so whole floats are accepted. */
    public function int(string $key): int
    {
        return self::asInt($this->data[$key] ?? null) ?? $this->fail($key, 'an integer');
    }

    public function nullableInt(string $key): ?int
    {
        return isset($this->data[$key]) ? $this->int($key) : null;
    }

    /**
     * @return list<int>
     */
    public function ints(string $key): array
    {
        $result = [];
        foreach ($this->array($key) as $value) {
            $result[] = self::asInt($value) ?? $this->fail($key, 'a list of integers');
        }

        return $result;
    }

    /**
     * A case of a string-backed enum.
     *
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T
     */
    public function enum(string $key, string $enum): BackedEnum
    {
        return $enum::tryFrom($this->string($key)) ?? $this->fail($key, 'a value of '.class_basename($enum));
    }

    public function bool(string $key): bool
    {
        $value = $this->data[$key] ?? null;

        return is_bool($value) ? $value : $this->fail($key, 'a boolean');
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $result = [];
        foreach ($this->array($key) as $value) {
            $result[] = is_string($value) ? $value : $this->fail($key, 'a list of strings');
        }

        return $result;
    }

    /**
     * Strings trimmed, empty ones left out.
     *
     * @return list<string>
     */
    public function terms(string $key): array
    {
        return array_values(array_filter(
            array_map(trim(...), $this->strings($key)),
            static fn (string $term): bool => $term !== '',
        ));
    }

    /** A nested object. */
    public function object(string $key): self
    {
        return new self($this->array($key), $this->pathTo($key));
    }

    public function nullableObject(string $key): ?self
    {
        return isset($this->data[$key]) ? $this->object($key) : null;
    }

    /**
     * A list of nested objects.
     *
     * @return list<self>
     */
    public function objects(string $key): array
    {
        $result = [];
        foreach ($this->array($key) as $i => $value) {
            $result[] = is_array($value) ? new self($value, $this->pathTo($key.'.'.$i)) : $this->fail($key, 'a list of objects');
        }

        return $result;
    }

    /**
     * A list of nested objects, empty when the key is missing or null.
     *
     * @return list<self>
     */
    public function optionalObjects(string $key): array
    {
        return isset($this->data[$key]) ? $this->objects($key) : [];
    }

    private static function asInt(mixed $value): ?int
    {
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        return is_int($value) ? $value : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function array(string $key): array
    {
        $value = $this->data[$key] ?? null;

        return is_array($value) ? $value : $this->fail($key, 'an array');
    }

    private function pathTo(string $key): string
    {
        return $this->path === '' ? $key : $this->path.'.'.$key;
    }

    /** The message names the path and types only, never the value: it may be confidential. */
    private function fail(string $key, string $expected): never
    {
        throw new UnexpectedValueException(sprintf('Expected "%s" to be %s, got %s.', $this->pathTo($key), $expected, get_debug_type($this->data[$key] ?? null)));
    }
}
