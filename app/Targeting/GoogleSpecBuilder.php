<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Connectors\Contracts\KeywordPlanner;
use App\Enums\Platform;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;

/**
 * Turns a model draft into a Google Ads block with keyword volumes and CPC ranges attached.
 */
final class GoogleSpecBuilder
{
    public function __construct(
        private readonly KeywordPlanner $planner,
        private readonly SensitiveAttributeGuard $guard,
    ) {}

    /**
     * @param  array<string, mixed>  $draft  the "google" part of the targeting draft
     * @return array<string, mixed>
     */
    public function build(Project $project, Persona $persona, array $draft, WarningBag $warnings): array
    {
        $keywords = [];
        foreach ((array) $draft['keywords'] as $keyword) {
            $text = trim(mb_strtolower((string) $keyword['text']));
            if ($text !== '' && ! isset($keywords[$text]) && $this->allowed($text, 'Keyword', $persona, $warnings)) {
                $keywords[$text] = ['text' => $text, 'match_type' => (string) $keyword['match_type']];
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

        $minVolume = (int) config('felt.min_monthly_search_volume');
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
        foreach (array_values((array) $draft['custom_segments']) as $segment) {
            $members = array_values(array_filter(
                array_map('strval', (array) $segment['members']),
                fn (string $member): bool => $this->allowed($member, 'Custom segment term', $persona, $warnings),
            ));
            if ($members !== []) {
                $segments[] = ['name' => (string) $segment['name'], 'type' => (string) $segment['type'], 'members' => $members];
            }
        }
        $audienceSegments = fn (string $key, string $kind): array => array_values(array_map(
            static fn (string $name): array => ['name' => $name, 'validated' => false],
            array_filter(array_map('strval', (array) $draft[$key]), fn (string $name): bool => $this->allowed($name, $kind, $persona, $warnings)),
        ));

        return [
            'keywords' => $withMetrics,
            'negative_keywords' => $this->negatives((array) $draft['negative_keywords']),
            'custom_segments' => $segments,
            'in_market_segments' => $audienceSegments('in_market_segments', 'In-market segment'),
            'affinity_segments' => $audienceSegments('affinity_segments', 'Affinity segment'),
            'demographics' => [
                'age_ranges' => array_values(array_map('strval', (array) $draft['age_ranges'])),
                'genders' => [],
            ],
            'locations' => $this->locations($project),
            'languages' => [[
                'language_constant' => 'languageConstants/'.Locale::googleLanguageId($project->language),
                'name' => Locale::languageName($project->language),
            ]],
            'ad_schedule' => $this->schedule((array) $draft['ad_schedule']),
            'volume_summary' => ['total_monthly_searches' => $total, 'status' => $status, 'currency' => $this->planner->currency()],
            'rationale' => (string) $draft['rationale'],
        ];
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
     * @param  array<int, mixed>  $negatives
     * @return list<array{text: string, match_type: string}>
     */
    public function negatives(array $negatives): array
    {
        $result = [];
        foreach ($negatives as $negative) {
            $text = trim(mb_strtolower((string) ($negative['text'] ?? '')));
            if ($text !== '') {
                $result[$text] = ['text' => $text, 'match_type' => (string) ($negative['match_type'] ?? 'BROAD')];
            }
        }

        return array_values($result);
    }

    /**
     * @return list<array<string, mixed>>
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
     * @param  array<int, mixed>  $schedule
     * @return list<array{day_of_week: string, start_hour: int, end_hour: int}>
     */
    private function schedule(array $schedule): array
    {
        $result = [];
        foreach ($schedule as $slot) {
            $start = (int) $slot['start_hour'];
            $end = max($start + 1, (int) $slot['end_hour']);
            foreach ((array) $slot['days'] as $day) {
                $result[] = ['day_of_week' => (string) $day, 'start_hour' => $start, 'end_hour' => min(24, $end)];
            }
        }

        return $result;
    }
}
