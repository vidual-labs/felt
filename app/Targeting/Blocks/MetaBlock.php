<?php

declare(strict_types=1);

namespace App\Targeting\Blocks;

use App\Targeting\MetaInterestValidator;

/**
 * The finished Meta block of one persona, as it is written to the targeting spec.
 *
 * @phpstan-import-type ValidatedOption from MetaInterestValidator
 *
 * @phpstan-type CustomLocation array{name: string, latitude: float, longitude: float, radius: int|float, distance_unit: string}
 * @phpstan-type GeoLocations array{countries: list<string>, custom_locations: list<CustomLocation>, zips: list<array{key: string, name: string}>, unresolved: list<string>}
 * @phpstan-type Exclusions array{interests: list<ValidatedOption>, behaviors: list<ValidatedOption>, custom_audiences: list<string>}
 * @phpstan-type Lookalike array{seed_source: string, percentage_tier: string, rationale: string, estimated_seed_size: int, seed_size_warning: bool}
 * @phpstan-type Reach array{lower: int|null, upper: int|null, status: string}
 */
final readonly class MetaBlock
{
    /**
     * @param  list<int>  $genders  Meta gender ids: 1 male, 2 female; empty = all
     * @param  GeoLocations  $geoLocations
     * @param  list<array{key: int, name: string}>  $locales
     * @param  list<ValidatedOption>  $interests
     * @param  list<ValidatedOption>  $behaviors
     * @param  Exclusions  $exclusions
     * @param  array{mode: string, publisher_platforms: list<string>, rationale: string}  $placements
     * @param  array{recommendation: string, rationale: string}  $audienceStrategy
     * @param  list<array{source: string, description: string, retention_days: int}>  $customAudienceSeeds
     * @param  list<Lookalike>  $lookalikes
     * @param  Reach  $reachEstimate
     * @param  list<string>  $restrictionsApplied
     */
    public function __construct(
        public int $ageMin,
        public int $ageMax,
        public array $genders,
        public string $genderRationale,
        public array $geoLocations,
        public array $locales,
        public array $interests,
        public array $behaviors,
        public array $exclusions,
        public array $placements,
        public array $audienceStrategy,
        public array $customAudienceSeeds,
        public array $lookalikes,
        public array $reachEstimate = ['lower' => null, 'upper' => null, 'status' => 'unavailable'],
        public array $restrictionsApplied = [],
    ) {}

    /**
     * A copy with the given parts replaced.
     *
     * @param  list<int>|null  $genders
     * @param  GeoLocations|null  $geoLocations
     * @param  Exclusions|null  $exclusions
     * @param  list<Lookalike>|null  $lookalikes
     * @param  Reach|null  $reachEstimate
     * @param  list<string>|null  $restrictionsApplied
     */
    public function with(
        ?int $ageMin = null,
        ?int $ageMax = null,
        ?array $genders = null,
        ?array $geoLocations = null,
        ?array $exclusions = null,
        ?array $lookalikes = null,
        ?array $reachEstimate = null,
        ?array $restrictionsApplied = null,
    ): self {
        return new self(
            $ageMin ?? $this->ageMin,
            $ageMax ?? $this->ageMax,
            $genders ?? $this->genders,
            $this->genderRationale,
            $geoLocations ?? $this->geoLocations,
            $this->locales,
            $this->interests,
            $this->behaviors,
            $exclusions ?? $this->exclusions,
            $this->placements,
            $this->audienceStrategy,
            $this->customAudienceSeeds,
            $lookalikes ?? $this->lookalikes,
            $reachEstimate ?? $this->reachEstimate,
            $restrictionsApplied ?? $this->restrictionsApplied,
        );
    }

    /**
     * Add interest exclusions, leaving out what the persona targets or already excludes.
     *
     * @param  list<ValidatedOption>  $interests
     */
    public function withExcludedInterests(array $interests): self
    {
        $exclusions = $this->exclusions;
        $known = array_column([...$this->interests, ...$this->behaviors, ...$exclusions['interests']], 'id');

        foreach ($interests as $interest) {
            if (! in_array($interest['id'], $known, true)) {
                $exclusions['interests'][] = $interest;
                $known[] = $interest['id'];
            }
        }

        return $this->with(exclusions: $exclusions);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'age_min' => $this->ageMin,
            'age_max' => $this->ageMax,
            'genders' => $this->genders,
            'gender_rationale' => $this->genderRationale,
            'geo_locations' => $this->geoLocations,
            'locales' => $this->locales,
            'interests' => $this->interests,
            'behaviors' => $this->behaviors,
            'exclusions' => $this->exclusions,
            'placements' => $this->placements,
            'audience_strategy' => $this->audienceStrategy,
            'custom_audience_seeds' => $this->customAudienceSeeds,
            'lookalikes' => $this->lookalikes,
            'reach_estimate' => $this->reachEstimate,
            'restrictions_applied' => $this->restrictionsApplied,
        ];
    }
}
