<?php

declare(strict_types=1);

namespace App\Targeting\Drafts;

use App\Support\ArrayReader;

/**
 * The "google" part of a targeting draft.
 *
 * @phpstan-type Keyword array{text: string, match_type: string}
 */
final readonly class GoogleDraft
{
    /**
     * @param  list<Keyword>  $keywords
     * @param  list<Keyword>  $negativeKeywords
     * @param  list<array{name: string, type: string, members: list<string>}>  $customSegments
     * @param  list<string>  $inMarketSegments
     * @param  list<string>  $affinitySegments
     * @param  list<string>  $ageRanges
     * @param  list<array{days: list<string>, start_hour: int, end_hour: int}>  $adSchedule
     */
    public function __construct(
        public array $keywords,
        public array $negativeKeywords,
        public array $customSegments,
        public array $inMarketSegments,
        public array $affinitySegments,
        public array $ageRanges,
        public array $adSchedule,
        public string $rationale,
    ) {}

    public static function read(ArrayReader $data): self
    {
        $keyword = static fn (ArrayReader $keyword): array => [
            'text' => $keyword->string('text'),
            'match_type' => $keyword->string('match_type'),
        ];

        return new self(
            keywords: array_map($keyword, $data->objects('keywords')),
            negativeKeywords: array_map($keyword, $data->objects('negative_keywords')),
            customSegments: array_map(static fn (ArrayReader $segment): array => [
                'name' => $segment->string('name'),
                'type' => $segment->string('type'),
                'members' => $segment->strings('members'),
            ], $data->objects('custom_segments')),
            inMarketSegments: $data->strings('in_market_segments'),
            affinitySegments: $data->strings('affinity_segments'),
            ageRanges: $data->strings('age_ranges'),
            adSchedule: array_map(static fn (ArrayReader $slot): array => [
                'days' => $slot->strings('days'),
                'start_hour' => $slot->int('start_hour'),
                'end_hour' => $slot->int('end_hour'),
            ], $data->objects('ad_schedule')),
            rationale: $data->string('rationale'),
        );
    }
}
