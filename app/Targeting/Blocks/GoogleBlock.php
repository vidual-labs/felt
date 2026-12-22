<?php

declare(strict_types=1);

namespace App\Targeting\Blocks;

use App\Targeting\Drafts\GoogleDraft;

/**
 * The finished Google Ads block of one persona, as it is written to the targeting spec.
 *
 * @phpstan-import-type Keyword from GoogleDraft
 *
 * @phpstan-type KeywordWithMetrics array{text: string, match_type: string, avg_monthly_searches: int|null, competition: string|null, cpc_low: float|null, cpc_high: float|null, currency: string|null}
 * @phpstan-type CustomSegment array{name: string, type: string, members: list<string>}
 * @phpstan-type AudienceSegment array{name: string, validated: false}
 * @phpstan-type Location array{type: string, geo_target_constant: string|null, name: string, latitude: float|null, longitude: float|null, radius_km: float|null}
 * @phpstan-type ScheduleSlot array{day_of_week: string, start_hour: int, end_hour: int}
 */
final readonly class GoogleBlock
{
    /**
     * @param  list<KeywordWithMetrics>  $keywords
     * @param  list<Keyword>  $negativeKeywords
     * @param  list<CustomSegment>  $customSegments
     * @param  list<AudienceSegment>  $inMarketSegments
     * @param  list<AudienceSegment>  $affinitySegments
     * @param  list<string>  $ageRanges
     * @param  list<Location>  $locations
     * @param  list<array{language_constant: string, name: string}>  $languages
     * @param  list<ScheduleSlot>  $adSchedule
     * @param  array{total_monthly_searches: int, status: string, currency: string}  $volumeSummary
     */
    public function __construct(
        public array $keywords,
        public array $negativeKeywords,
        public array $customSegments,
        public array $inMarketSegments,
        public array $affinitySegments,
        public array $ageRanges,
        public array $locations,
        public array $languages,
        public array $adSchedule,
        public array $volumeSummary,
        public string $rationale,
    ) {}

    /**
     * Add negative keywords, leaving out any that would block a keyword the persona bids on.
     *
     * @param  list<Keyword>  $negatives
     */
    public function withNegativeKeywords(array $negatives): self
    {
        $merged = [];
        foreach ([...$this->negativeKeywords, ...$negatives] as $negative) {
            if (! $this->bidsOn($negative['text'])) {
                $merged[$negative['text']] = $negative;
            }
        }

        return new self(
            $this->keywords,
            array_values($merged),
            $this->customSegments,
            $this->inMarketSegments,
            $this->affinitySegments,
            $this->ageRanges,
            $this->locations,
            $this->languages,
            $this->adSchedule,
            $this->volumeSummary,
            $this->rationale,
        );
    }

    /** Whether one of the persona's own keywords contains the term as whole words. */
    private function bidsOn(string $term): bool
    {
        foreach ($this->keywords as $keyword) {
            if (str_contains(' '.$keyword['text'].' ', ' '.$term.' ')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'keywords' => $this->keywords,
            'negative_keywords' => $this->negativeKeywords,
            'custom_segments' => $this->customSegments,
            'in_market_segments' => $this->inMarketSegments,
            'affinity_segments' => $this->affinitySegments,
            'demographics' => ['age_ranges' => $this->ageRanges, 'genders' => []],
            'locations' => $this->locations,
            'languages' => $this->languages,
            'ad_schedule' => $this->adSchedule,
            'volume_summary' => $this->volumeSummary,
            'rationale' => $this->rationale,
        ];
    }
}
