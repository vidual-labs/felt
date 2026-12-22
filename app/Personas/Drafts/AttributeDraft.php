<?php

declare(strict_types=1);

namespace App\Personas\Drafts;

use App\Enums\EvidenceLevel;
use App\Support\ArrayReader;

/**
 * One persona attribute as the cloud model drafted it. Evidence level and signals are claims: the
 * EvidenceLevelResolver checks them before anything is stored.
 */
final readonly class AttributeDraft
{
    /**
     * @param  list<int>  $signalIds
     */
    public function __construct(
        public string $category,
        public string $label,
        public string $value,
        public string $rationale,
        public EvidenceLevel $evidenceLevel,
        public array $signalIds,
    ) {}

    public static function read(ArrayReader $data): self
    {
        return new self(
            category: $data->string('category'),
            label: $data->string('label'),
            value: $data->string('value'),
            rationale: $data->string('rationale'),
            evidenceLevel: $data->enum('evidence_level', EvidenceLevel::class),
            signalIds: $data->ints('signal_ids'),
        );
    }
}
