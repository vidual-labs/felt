<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Lenient typed reads from the JSON of external APIs, which send numbers as strings and leave fields out.
 * A value that is missing or unusable reads as null (or an empty list), and the connector decides what that
 * means. Model output is checked against a schema and read with the strict {@see ArrayReader} instead.
 */
final readonly class ResponseReader
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    private function __construct(private array $data) {}

    /** Anything but an object or list reads as empty. */
    public static function of(mixed $data): self
    {
        return new self(is_array($data) ? $data : []);
    }

    /** The first of the keys that holds text or a number; empty text counts as missing. */
    public function text(string ...$keys): ?string
    {
        foreach ($keys as $key) {
            $value = self::asText($this->data[$key] ?? null);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /** The first of the keys that holds a number, also one sent as text ("1900"). */
    public function int(string ...$keys): ?int
    {
        foreach ($keys as $key) {
            $value = $this->data[$key] ?? null;
            if (is_numeric($value)) {
                return (int) $value;
            }
        }

        return null;
    }

    public function float(string $key): ?float
    {
        $value = $this->data[$key] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @return list<string>
     */
    public function texts(string $key): array
    {
        $value = $this->data[$key] ?? null;

        return is_array($value) ? array_values(array_filter(array_map(self::asText(...), $value), is_string(...))) : [];
    }

    /** A nested object; empty when it is missing. */
    public function object(string $key): self
    {
        return self::of($this->data[$key] ?? null);
    }

    /**
     * The nested objects of a list; other entries are left out.
     *
     * @return list<self>
     */
    public function objects(string $key): array
    {
        $value = $this->data[$key] ?? null;

        return is_array($value) ? array_values(array_map(self::of(...), array_filter($value, is_array(...)))) : [];
    }

    private static function asText(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }
}
