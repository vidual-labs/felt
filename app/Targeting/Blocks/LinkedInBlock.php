<?php

declare(strict_types=1);

namespace App\Targeting\Blocks;

use App\Targeting\LinkedInOptionValidator;

/**
 * The finished LinkedIn block of one persona, as it is written to the targeting spec.
 *
 * @phpstan-import-type ValidatedEntity from LinkedInOptionValidator
 *
 * @phpstan-type AudienceCount array{total: int|null, status: string}
 */
final readonly class LinkedInBlock
{
    /**
     * @param  list<ValidatedEntity>  $locations
     * @param  list<string>  $unresolvedLocations
     * @param  list<ValidatedEntity>  $interfaceLocales
     * @param  list<ValidatedEntity>  $jobTitles
     * @param  list<ValidatedEntity>  $skills
     * @param  list<ValidatedEntity>  $jobFunctions
     * @param  list<ValidatedEntity>  $seniorities
     * @param  list<ValidatedEntity>  $industries
     * @param  list<ValidatedEntity>  $companySizes
     * @param  list<ValidatedEntity>  $exclusions
     * @param  array{enabled: bool, rationale: string}  $audienceExpansion
     * @param  AudienceCount  $audienceCount
     * @param  list<string>  $restrictionsApplied
     */
    public function __construct(
        public array $locations,
        public array $unresolvedLocations,
        public array $interfaceLocales,
        public array $jobTitles,
        public array $skills,
        public array $jobFunctions,
        public array $seniorities,
        public array $industries,
        public array $companySizes,
        public array $exclusions,
        public array $audienceExpansion,
        public string $rationale,
        public array $audienceCount = ['total' => null, 'status' => 'unavailable'],
        public array $restrictionsApplied = [],
    ) {}

    /**
     * Add exclusions, leaving out what the persona targets or already excludes.
     *
     * @param  list<ValidatedEntity>  $entities
     */
    public function withExclusions(array $entities): self
    {
        $exclusions = $this->exclusions;
        $known = array_column([
            ...$this->jobTitles,
            ...$this->skills,
            ...$this->jobFunctions,
            ...$this->seniorities,
            ...$this->industries,
            ...$this->companySizes,
            ...$exclusions,
        ], 'urn');

        foreach ($entities as $entity) {
            if (! in_array($entity['urn'], $known, true)) {
                $exclusions[] = $entity;
                $known[] = $entity['urn'];
            }
        }

        return $this->copy($exclusions, $this->audienceCount);
    }

    /**
     * @param  AudienceCount  $audienceCount
     */
    public function withAudienceCount(array $audienceCount): self
    {
        return $this->copy($this->exclusions, $audienceCount);
    }

    /**
     * @param  list<ValidatedEntity>  $exclusions
     * @param  AudienceCount  $audienceCount
     */
    private function copy(array $exclusions, array $audienceCount): self
    {
        return new self(
            $this->locations,
            $this->unresolvedLocations,
            $this->interfaceLocales,
            $this->jobTitles,
            $this->skills,
            $this->jobFunctions,
            $this->seniorities,
            $this->industries,
            $this->companySizes,
            $exclusions,
            $this->audienceExpansion,
            $this->rationale,
            $audienceCount,
            $this->restrictionsApplied,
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
            'interface_locales' => $this->interfaceLocales,
            'job_titles' => $this->jobTitles,
            'skills' => $this->skills,
            'job_functions' => $this->jobFunctions,
            'seniorities' => $this->seniorities,
            'industries' => $this->industries,
            'company_sizes' => $this->companySizes,
            'exclusions' => $this->exclusions,
            'audience_expansion' => $this->audienceExpansion,
            'rationale' => $this->rationale,
            'audience_count' => $this->audienceCount,
            'restrictions_applied' => $this->restrictionsApplied,
        ];
    }
}
