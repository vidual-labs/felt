<?php

declare(strict_types=1);

namespace App\Targeting\Blocks;

use App\Targeting\TikTokOptionValidator;

/**
 * The finished TikTok block of one persona, as it is written to the targeting spec.
 *
 * @phpstan-import-type ValidatedOption from TikTokOptionValidator
 *
 * @phpstan-type Interactions array{categories: list<ValidatedOption>, user_actions: list<string>, period_days: int}
 * @phpstan-type AudienceSize array{lower: int|null, upper: int|null, status: string}
 */
final readonly class TikTokBlock
{
    /**
     * @param  list<ValidatedOption>  $locations
     * @param  list<string>  $unresolvedLocations
     * @param  list<ValidatedOption>  $languages
     * @param  list<string>  $ageGroups
     * @param  list<ValidatedOption>  $interests
     * @param  Interactions  $videoInteractions
     * @param  Interactions  $creatorInteractions
     * @param  list<string>  $excludedCustomAudiences
     * @param  array{enabled: bool, rationale: string}  $targetingExpansion
     * @param  AudienceSize  $audienceSize
     * @param  list<string>  $restrictionsApplied
     */
    public function __construct(
        public array $locations,
        public array $unresolvedLocations,
        public array $languages,
        public array $ageGroups,
        public string $gender,
        public array $interests,
        public array $videoInteractions,
        public array $creatorInteractions,
        public array $excludedCustomAudiences,
        public array $targetingExpansion,
        public string $rationale,
        public array $audienceSize = ['lower' => null, 'upper' => null, 'status' => 'unavailable'],
        public array $restrictionsApplied = [],
    ) {}

    /**
     * A copy with the given parts replaced.
     *
     * @param  list<string>|null  $ageGroups
     * @param  AudienceSize|null  $audienceSize
     * @param  list<string>|null  $restrictionsApplied
     */
    public function with(?array $ageGroups = null, ?string $gender = null, ?array $audienceSize = null, ?array $restrictionsApplied = null): self
    {
        return new self(
            $this->locations,
            $this->unresolvedLocations,
            $this->languages,
            $ageGroups ?? $this->ageGroups,
            $gender ?? $this->gender,
            $this->interests,
            $this->videoInteractions,
            $this->creatorInteractions,
            $this->excludedCustomAudiences,
            $this->targetingExpansion,
            $this->rationale,
            $audienceSize ?? $this->audienceSize,
            $restrictionsApplied ?? $this->restrictionsApplied,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'locations' => $this->locations,
            'unresolved_locations' => $this->unresolvedLocations,
            'languages' => $this->languages,
            'age_groups' => $this->ageGroups,
            'gender' => $this->gender,
            'interests' => $this->interests,
            'video_interactions' => $this->videoInteractions,
            'creator_interactions' => $this->creatorInteractions,
            'excluded_custom_audiences' => $this->excludedCustomAudiences,
            'targeting_expansion' => $this->targetingExpansion,
            'rationale' => $this->rationale,
            'audience_size' => $this->audienceSize,
            'restrictions_applied' => $this->restrictionsApplied,
        ];
    }
}
