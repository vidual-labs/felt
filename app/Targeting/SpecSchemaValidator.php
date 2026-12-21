<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Support\JsonSchemaValidator;

/**
 * Validates targeting specs against the JSON schema of their own schema_version
 * (resources/schemas/targeting-spec.v{major}.json). Older versions stay readable and valid.
 */
final class SpecSchemaValidator
{
    /** Schema of the specs felt writes now. */
    public const SCHEMA = 'targeting-spec.v4';

    /** schema_version => schema file. */
    public const SCHEMAS = [
        '1.0.0' => 'targeting-spec.v1',
        '2.0.0' => 'targeting-spec.v2',
        '3.0.0' => 'targeting-spec.v3',
        '4.0.0' => 'targeting-spec.v4',
    ];

    public function __construct(private readonly JsonSchemaValidator $validator) {}

    /**
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public function errors(array $spec): array
    {
        $version = $spec['schema_version'] ?? null;
        $schema = is_string($version) ? (self::SCHEMAS[$version] ?? null) : null;
        if ($schema === null) {
            return [sprintf('Unknown schema_version %s; known: %s.', json_encode($version), implode(', ', array_keys(self::SCHEMAS)))];
        }

        return $this->validator->validate($spec, $this->validator->schema($schema));
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public function assertValid(array $spec): void
    {
        $errors = $this->errors($spec);
        if ($errors !== []) {
            throw new InvalidSpecException('Targeting spec does not match its schema: '.implode('; ', $errors));
        }

        foreach ((array) ($spec['personas'] ?? []) as $persona) {
            if (! is_array($persona)) {
                continue;
            }
            if (is_array($persona['meta'] ?? null)) {
                MetaInterestValidator::assertAllValidated($persona['meta']);
            }
            if (is_array($persona['linkedin'] ?? null)) {
                LinkedInOptionValidator::assertAllValidated($persona['linkedin']);
            }
            if (is_array($persona['tiktok'] ?? null)) {
                TikTokOptionValidator::assertAllValidated($persona['tiktok']);
            }
            if (is_array($persona['exclusion_contributions'] ?? null)) {
                LinkedInOptionValidator::assertAllValidated(['exclusions' => $persona['exclusion_contributions']['linkedin'] ?? []]);
            }
        }
    }
}
