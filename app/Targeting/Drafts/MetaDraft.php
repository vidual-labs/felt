<?php

declare(strict_types=1);

namespace App\Targeting\Drafts;

use App\Support\ArrayReader;

/**
 * The "meta" part of a targeting draft.
 *
 * @phpstan-type LookalikeDraft array{seed_source: string, percentage_tier: string, rationale: string, estimated_seed_size: int}
 */
final readonly class MetaDraft
{
    /**
     * @param  list<string>  $genders
     * @param  list<string>  $interestTerms
     * @param  list<string>  $behaviorTerms
     * @param  list<string>  $exclusionTerms
     * @param  array{mode: string, publisher_platforms: list<string>, rationale: string}  $placements
     * @param  array{recommendation: string, rationale: string}  $audienceStrategy
     * @param  list<array{source: string, description: string, retention_days: int}>  $customAudienceSeeds
     * @param  list<LookalikeDraft>  $lookalikes
     */
    public function __construct(
        public int $ageMin,
        public int $ageMax,
        public bool $genderRelevant,
        public array $genders,
        public string $genderRationale,
        public array $interestTerms,
        public array $behaviorTerms,
        public array $exclusionTerms,
        public array $placements,
        public array $audienceStrategy,
        public array $customAudienceSeeds,
        public array $lookalikes,
    ) {}

    public static function read(ArrayReader $data): self
    {
        $placements = $data->object('placements');
        $strategy = $data->object('audience_strategy');

        return new self(
            ageMin: $data->int('age_min'),
            ageMax: $data->int('age_max'),
            genderRelevant: $data->bool('gender_relevant'),
            genders: $data->strings('genders'),
            genderRationale: $data->string('gender_rationale'),
            interestTerms: $data->terms('interest_terms'),
            behaviorTerms: $data->terms('behavior_terms'),
            exclusionTerms: $data->terms('exclusion_terms'),
            placements: [
                'mode' => $placements->string('mode'),
                'publisher_platforms' => $placements->strings('publisher_platforms'),
                'rationale' => $placements->string('rationale'),
            ],
            audienceStrategy: [
                'recommendation' => $strategy->string('recommendation'),
                'rationale' => $strategy->string('rationale'),
            ],
            customAudienceSeeds: array_map(static fn (ArrayReader $seed): array => [
                'source' => $seed->string('source'),
                'description' => $seed->string('description'),
                'retention_days' => $seed->int('retention_days'),
            ], $data->objects('custom_audience_seeds')),
            lookalikes: array_map(static fn (ArrayReader $lookalike): array => [
                'seed_source' => $lookalike->string('seed_source'),
                'percentage_tier' => $lookalike->string('percentage_tier'),
                'rationale' => $lookalike->string('rationale'),
                'estimated_seed_size' => $lookalike->int('estimated_seed_size'),
            ], $data->objects('lookalikes')),
        );
    }
}
