<?php

declare(strict_types=1);

namespace App\Personas\Drafts;

use App\Enums\PersonaType;
use App\Support\ArrayReader;

/**
 * A new persona the local model drafted for a customer segment no persona covers.
 */
final readonly class SegmentPersonaDraft
{
    /**
     * @param  list<RefinedAttributeDraft>  $attributes
     */
    public function __construct(
        public int $segmentIndex,
        public PersonaType $type,
        public string $name,
        public string $headline,
        public string $summary,
        public array $attributes,
    ) {}

    public static function read(ArrayReader $data): self
    {
        return new self(
            segmentIndex: $data->int('segment_index'),
            type: $data->enum('type', PersonaType::class),
            name: $data->string('name'),
            headline: $data->string('headline'),
            summary: $data->string('summary'),
            attributes: array_map(RefinedAttributeDraft::read(...), $data->objects('attributes')),
        );
    }
}
