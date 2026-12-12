<?php

declare(strict_types=1);

namespace App\Llm;

/**
 * Removes JSON Schema keywords that provider-side structured output does not support.
 * The full schema (with these constraints) is still enforced locally by StructuredOutput.
 */
final class SchemaSanitizer
{
    private const UNSUPPORTED = [
        'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf',
        'minLength', 'maxLength', 'pattern', 'minItems', 'maxItems', 'uniqueItems',
        '$schema', '$id', 'title', 'examples', 'default',
    ];

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function forProvider(array $schema): array
    {
        /** @var array<string, mixed> $clean */
        $clean = self::clean($schema);

        return $clean;
    }

    private static function clean(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }

        $result = [];
        foreach ($node as $key => $value) {
            if (is_string($key) && in_array($key, self::UNSUPPORTED, true)) {
                continue;
            }
            // Keep property names under "properties" untouched even if they collide with a keyword.
            $result[$key] = $key === 'properties' && is_array($value)
                ? array_map(self::clean(...), $value)
                : self::clean($value);
        }

        return $result;
    }
}
