<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Targeting\Blocks\MetaBlock;
use App\Targeting\MetaInterestValidator;

/**
 * Small platform blocks to start from in tests; change parts with with().
 *
 * @phpstan-import-type ValidatedOption from MetaInterestValidator
 */
final class SpecBlocks
{
    /**
     * @param  list<ValidatedOption>  $interests
     */
    public static function meta(array $interests = []): MetaBlock
    {
        return new MetaBlock(
            ageMin: 25,
            ageMax: 44,
            genders: [],
            genderRationale: '',
            geoLocations: ['countries' => ['DE'], 'custom_locations' => [], 'zips' => [], 'unresolved' => []],
            locales: [],
            interests: $interests,
            behaviors: [],
            exclusions: ['interests' => [], 'behaviors' => [], 'custom_audiences' => []],
            placements: ['mode' => 'advantage_plus', 'publisher_platforms' => [], 'rationale' => ''],
            audienceStrategy: ['recommendation' => 'open', 'rationale' => ''],
            customAudienceSeeds: [],
            lookalikes: [],
        );
    }

    /**
     * @return ValidatedOption
     */
    public static function metaOption(string $id, string $name): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'validated' => true,
            'source_term' => $name,
            'match' => 'exact',
            'path' => [],
            'audience_size_lower_bound' => null,
            'audience_size_upper_bound' => null,
        ];
    }
}
