<?php

declare(strict_types=1);

namespace App\Personas\Drafts;

use App\Support\ArrayReader;

/**
 * What the local model adds from confidential input (persona_refinement). Personas and segments are
 * referenced by the index they had in the prompt.
 */
final readonly class RefinementDraft
{
    /**
     * @param  list<array{persona: int, attribute: RefinedAttributeDraft}>  $attributes
     * @param  list<array{segment: int, persona: int|null}>  $segmentMatches
     * @param  list<SegmentPersonaDraft>  $newPersonas
     */
    public function __construct(
        public array $attributes,
        public array $segmentMatches,
        public array $newPersonas,
    ) {}

    /**
     * @param  array<string, mixed>  $data  model output, already validated against its schema
     */
    public static function fromArray(array $data): self
    {
        $reader = new ArrayReader($data);

        return new self(
            attributes: array_map(
                static fn (ArrayReader $a): array => ['persona' => $a->int('persona_index'), 'attribute' => RefinedAttributeDraft::read($a)],
                $reader->objects('attributes'),
            ),
            segmentMatches: array_map(
                static fn (ArrayReader $m): array => ['segment' => $m->int('segment_index'), 'persona' => $m->nullableInt('persona_index')],
                $reader->optionalObjects('segment_matches'),
            ),
            newPersonas: array_map(SegmentPersonaDraft::read(...), $reader->optionalObjects('new_personas')),
        );
    }
}
