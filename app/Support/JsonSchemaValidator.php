<?php

declare(strict_types=1);

namespace App\Support;

use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use RuntimeException;

/**
 * Thin wrapper around opis/json-schema that works with PHP arrays and schema files.
 */
final class JsonSchemaValidator
{
    /** @var array<string, array<string, mixed>> */
    private array $schemas = [];

    /**
     * Load a schema from resources/schemas (relative path without extension), cached per request.
     *
     * @return array<string, mixed>
     */
    public function schema(string $name): array
    {
        if (! isset($this->schemas[$name])) {
            $path = resource_path('schemas/'.$name.'.json');
            if (! is_file($path)) {
                throw new RuntimeException("JSON schema [{$name}] not found at {$path}.");
            }
            try {
                /** @var array<string, mixed> $schema */
                $schema = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new RuntimeException("JSON schema [{$name}] is not valid JSON: {$e->getMessage()}", previous: $e);
            }
            $this->schemas[$name] = $schema;
        }

        return $this->schemas[$name];
    }

    /**
     * @param  array<mixed>  $data
     * @param  array<string, mixed>  $schema
     * @return list<string> human readable errors, empty if valid
     */
    public function validate(array $data, array $schema): array
    {
        $validator = new Validator;
        $validator->setMaxErrors(10);

        $result = $validator->validate(self::toObject($data), self::toObject($schema));
        if ($result->isValid()) {
            return [];
        }

        $error = $result->error();
        if ($error === null) {
            return ['Unknown validation error.'];
        }

        $errors = [];
        foreach ((new ErrorFormatter)->format($error, true) as $path => $messages) {
            foreach ((array) $messages as $message) {
                $errors[] = ($path === '/' || $path === '' ? '(root)' : $path).': '.$message;
            }
        }

        return $errors;
    }

    /**
     * Convert decoded JSON arrays to the stdClass representation the validator expects.
     * Lists stay arrays, associative arrays become objects.
     *
     * @param  array<mixed>  $data
     */
    private static function toObject(array $data): mixed
    {
        return json_decode((string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }
}
