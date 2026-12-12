<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Project;
use App\Models\TargetingSpec;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TargetingSpec>
 */
class TargetingSpecFactory extends Factory
{
    protected $model = TargetingSpec::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'version' => 1,
            'schema_version' => '1.0.0',
            'spec' => self::minimalSpec(),
        ];
    }

    /**
     * Smallest spec that is valid against targeting-spec.v1.json.
     *
     * @return array<string, mixed>
     */
    public static function minimalSpec(): array
    {
        return [
            'schema_version' => '1.0.0',
            'spec_version' => 1,
            'generated_at' => '2026-12-12T10:00:00+00:00',
            'generator' => ['name' => 'felt', 'version' => '0.1.0'],
            'provenance' => ['uses_fakes' => true, 'llm' => ['cloud' => 'fake-cloud', 'local' => 'fake-local'], 'connectors' => ['meta_targeting' => 'fake']],
            'project' => [
                'id' => '01JTEST',
                'client_name' => 'Test client',
                'website' => null,
                'language' => 'de',
                'regions' => [['type' => 'country', 'label' => 'Germany', 'country' => 'DE', 'latitude' => null, 'longitude' => null, 'radius_km' => null, 'postal_codes' => []]],
                'dimensions' => ['market_relationship' => 'b2c', 'reach' => 'national', 'decision_mode' => 'impulse', 'campaign_goal' => 'sales', 'ticket_size' => 'low'],
            ],
            'special_ad_categories' => [],
            'personas' => [[
                'id' => 'p1',
                'type' => 'buyer',
                'name' => 'Buyer',
                'headline' => 'Buyer',
                'summary' => 'A buyer.',
                'is_negative' => false,
                'primary_platform' => 'meta',
                'classification' => 'public',
                'evidence' => ['sourced' => 1, 'plausible' => 0, 'hypothesis' => 0],
                'meta' => [
                    'age_min' => 25, 'age_max' => 44, 'genders' => [], 'gender_rationale' => '',
                    'geo_locations' => ['countries' => ['DE'], 'custom_locations' => [], 'zips' => [], 'unresolved' => []],
                    'locales' => [['key' => 5, 'name' => 'German']],
                    'interests' => [[
                        'id' => '990100000001', 'name' => 'Wine', 'validated' => true, 'source_term' => 'Wine', 'match' => 'exact',
                        'path' => [], 'audience_size_lower_bound' => null, 'audience_size_upper_bound' => null,
                    ]],
                    'behaviors' => [],
                    'exclusions' => ['interests' => [], 'behaviors' => [], 'custom_audiences' => []],
                    'placements' => ['mode' => 'advantage_plus', 'publisher_platforms' => [], 'rationale' => ''],
                    'audience_strategy' => ['recommendation' => 'advantage_plus_audience', 'rationale' => ''],
                    'custom_audience_seeds' => [],
                    'lookalikes' => [],
                    'reach_estimate' => ['lower' => null, 'upper' => null, 'status' => 'unavailable'],
                    'restrictions_applied' => [],
                ],
                'google' => null,
                'exclusion_contributions' => null,
            ]],
            'warnings' => [],
        ];
    }
}
