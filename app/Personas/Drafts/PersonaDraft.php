<?php

declare(strict_types=1);

namespace App\Personas\Drafts;

use App\Enums\PersonaType;
use App\Support\ArrayReader;

/**
 * One persona as the cloud model drafted it (persona_generation).
 */
final readonly class PersonaDraft
{
    /**
     * @param  list<AttributeDraft>  $attributes
     */
    public function __construct(
        public PersonaType $type,
        public string $name,
        public string $headline,
        public string $summary,
        public array $attributes,
    ) {}

    /**
     * @param  array<string, mixed>  $data  model output, already validated against its schema
     * @return list<self>
     */
    public static function listFromArray(array $data): array
    {
        return array_map(self::read(...), (new ArrayReader($data))->objects('personas'));
    }

    private static function read(ArrayReader $data): self
    {
        return new self(
            type: $data->enum('type', PersonaType::class),
            name: $data->string('name'),
            headline: $data->string('headline'),
            summary: $data->string('summary'),
            attributes: array_map(AttributeDraft::read(...), $data->objects('attributes')),
        );
    }
}
