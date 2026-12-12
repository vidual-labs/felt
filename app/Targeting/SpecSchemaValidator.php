<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Support\JsonSchemaValidator;

/**
 * Validates targeting specs against the versioned JSON schema (resources/schemas/targeting-spec.v1.json).
 */
final class SpecSchemaValidator
{
    public const SCHEMA = 'targeting-spec.v1';

    public function __construct(private readonly JsonSchemaValidator $validator) {}

    /**
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public function errors(array $spec): array
    {
        return $this->validator->validate($spec, $this->validator->schema(self::SCHEMA));
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public function assertValid(array $spec): void
    {
        $errors = $this->errors($spec);
        if ($errors !== []) {
            throw new InvalidSpecException('Targeting spec does not match schema '.self::SCHEMA.': '.implode('; ', $errors));
        }

        foreach ((array) ($spec['personas'] ?? []) as $persona) {
            if (is_array($persona) && is_array($persona['meta'] ?? null)) {
                MetaInterestValidator::assertAllValidated($persona['meta']);
            }
        }
    }
}
