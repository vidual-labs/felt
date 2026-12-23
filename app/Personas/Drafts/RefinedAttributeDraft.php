<?php

declare(strict_types=1);

namespace App\Personas\Drafts;

use App\Support\ArrayReader;

/**
 * One persona attribute the local model derived from confidential input.
 */
final readonly class RefinedAttributeDraft
{
    /**
     * @param  string  $source  the input it comes from: briefing or customer_data
     */
    public function __construct(
        public string $category,
        public string $label,
        public string $value,
        public string $rationale,
        public string $source,
    ) {}

    public static function read(ArrayReader $data): self
    {
        return new self(
            category: $data->string('category'),
            label: $data->string('label'),
            value: $data->string('value'),
            rationale: $data->string('rationale'),
            source: $data->string('source'),
        );
    }
}
