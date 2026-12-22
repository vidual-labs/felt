<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Connectors\Contracts\KeywordPlanner;
use App\Enums\Platform;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;
use App\Targeting\Blocks\GoogleBlock;
use App\Targeting\Drafts\GoogleDraft;

/**
 * Turns a model draft into a Google Ads block with keyword volumes and CPC ranges attached.
 *
 * @phpstan-import-type Keyword from GoogleDraft
 * @phpstan-import-type AudienceSegment from GoogleBlock
 * @phpstan-import-type Location from GoogleBlock
 * @phpstan-import-type ScheduleSlot from GoogleBlock
 */
final class GoogleSpecBuilder
{
    public function __construct(
        private readonly KeywordPlanner $planner,
        private readonly SensitiveAttributeGuard $guard,
    ) {}

    public function build(Project $project, Persona $persona, GoogleDraft $draft, WarningBag $warnings): GoogleBlock
    {
        $keywords = [];
        foreach ($draft->keywords as $keyword) {
            $text = trim(mb_strtolower($keyword['text']));
            if ($text !== '' && ! isset($keywords[$text]) && $this->allowed($text, 'Keyword', $persona, $warnings)) {
                $keywords[$text] = ['text' => $text, 'match_type' => $keyword['match_type']];
            }
        }

        $metrics = $this->planner->metrics(
            array_keys($keywords),
            Locale::googleGeoTargetIds($project->countries()),
            Locale::googleLanguageId($project->language),
        );

        $total = 0;
        $withMetrics = [];
        foreach ($keywords as $text => $keyword) {
            $metric = $metrics[$text] ?? null;
            $total += $metric->avgMonthlySearches ?? 0;
            $withMetrics[] = $keyword + [
                'avg_monthly_searches' => $metric?->avgMonthlySearches,
                'competition' => $metric?->competition,
                'cpc_low' => $metric?->cpcLow,
                'cpc_high' => $metric?->cpcHigh,
                'currency' => $metric !== null ? $this->planner->currency() : null,
            ];
        }

        $minVolume = config()->integer('felt.min_monthly_search_volume');
        $status = $total >= $minVolume ? 'ok' : 'low';
        if ($status === 'low' && $withMetrics !== []) {
            $warnings->add(
                WarningCode::LowSearchVolume,
                WarningSeverity::Warning,
                sprintf('The keyword set has about %s searches per month (threshold %s). Search alone will not carry this persona; combine with Meta or broaden the keywords.', number_format($total), number_format($minVolume)),
                Platform::Google,
                $persona->public_id,
            );
        }

        $segments = [];
        foreach ($draft->customSegments as $segment) {
            $members = array_values(array_filter(
                $segment['members'],
                fn (string $member): bool => $this->allowed($member, 'Custom segment term', $persona, $warnings),
            ));
            if ($members !== []) {
                $segments[] = ['name' => $segment['name'], 'type' => $segment['type'], 'members' => $members];
            }
        }

        return new GoogleBlock(
            keywords: $withMetrics,
            negativeKeywords: $this->negatives($draft->negativeKeywords),
            customSegments: $segments,
            inMarketSegments: $this->audienceSegments($draft->inMarketSegments, 'In-market segment', $persona, $warnings),
            affinitySegments: $this->audienceSegments($draft->affinitySegments, 'Affinity segment', $persona, $warnings),
            ageRanges: $draft->ageRanges,
            locations: $this->locations($project),
            languages: [[
                'language_constant' => 'languageConstants/'.Locale::googleLanguageId($project->language),
                'name' => Locale::languageName($project->language),
            ]],
            adSchedule: $this->schedule($draft->adSchedule),
            volumeSummary: ['total_monthly_searches' => $total, 'status' => $status, 'currency' => $this->planner->currency()],
            rationale: $draft->rationale,
        );
    }

    /**
     * Segment names are suggestions: Google has no lookup felt could check them with.
     *
     * @param  list<string>  $names
     * @return list<AudienceSegment>
     */
    private function audienceSegments(array $names, string $kind, Persona $persona, WarningBag $warnings): array
    {
        $segments = [];
        foreach ($names as $name) {
            if ($this->allowed($name, $kind, $persona, $warnings)) {
                $segments[] = ['name' => $name, 'validated' => false];
            }
        }

        return $segments;
    }

    /**
     * Sensitive terms (health, religion, politics, sexual orientation, ethnicity, trade union membership) never reach the Google block.
     */
    private function allowed(string $term, string $kind, Persona $persona, WarningBag $warnings): bool
    {
        $category = $this->guard->check($term);
        if ($category === null) {
            return true;
        }

        $warnings->add(
            WarningCode::SensitiveAttributeExcluded,
            WarningSeverity::Critical,
            sprintf('%s "%s" would target people by %s. Sensitive segments are not allowed and were excluded.', $kind, $term, SensitiveAttributeGuard::label($category)),
            Platform::Google,
            $persona->public_id,
            ['term' => $term, 'category' => $category],
        );

        return false;
    }

    /**
     * @param  list<Keyword>  $negatives
     * @return list<Keyword>
     */
    public function negatives(array $negatives): array
    {
        $result = [];
        foreach ($negatives as $negative) {
            $text = trim(mb_strtolower($negative['text']));
            if ($text !== '') {
                $result[$text] = ['text' => $text, 'match_type' => $negative['match_type']];
            }
        }

        return array_values($result);
    }

    /**
     * @return list<Location>
     */
    private function locations(Project $project): array
    {
        $locations = [];
        foreach ($project->regionList() as $region) {
            if ($region->latitude !== null && $region->longitude !== null && $region->type !== 'country') {
                $locations[] = [
                    'type' => 'proximity',
                    'geo_target_constant' => null,
                    'name' => $region->label,
                    'latitude' => $region->latitude,
                    'longitude' => $region->longitude,
                    'radius_km' => (float) ($region->radiusKm ?? 15),
                ];

                continue;
            }
            if ($region->type === 'postal_codes') {
                foreach ($region->postalCodes as $zip) {
                    $locations[] = ['type' => 'postal_code', 'geo_target_constant' => null, 'name' => $region->country.' '.$zip, 'latitude' => null, 'longitude' => null, 'radius_km' => null];
                }

                continue;
            }
            $id = Locale::googleGeoTargetId($region->country);
            $locations[] = [
                'type' => 'geo_target_constant',
                'geo_target_constant' => $id !== null && $region->type === 'country' ? 'geoTargetConstants/'.$id : null,
                'name' => $region->type === 'country' ? Locale::countryName($region->country) : $region->label.', '.$region->country,
                'latitude' => null,
                'longitude' => null,
                'radius_km' => null,
            ];
        }

        return $locations;
    }

    /**
     * @param  list<array{days: list<string>, start_hour: int, end_hour: int}>  $schedule
     * @return list<ScheduleSlot>
     */
    private function schedule(array $schedule): array
    {
        $result = [];
        foreach ($schedule as $slot) {
            $start = $slot['start_hour'];
            $end = max($start + 1, $slot['end_hour']);
            foreach ($slot['days'] as $day) {
                $result[] = ['day_of_week' => $day, 'start_hour' => $start, 'end_hour' => min(24, $end)];
            }
        }

        return $result;
    }
}
