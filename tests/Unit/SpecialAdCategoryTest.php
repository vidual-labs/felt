<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\SpecialAdCategory;
use App\Models\Project;
use App\Targeting\SpecialAdCategoryDetector;
use App\Targeting\SpecialAdCategoryPolicy;
use Database\Factories\TargetingSpecFactory;
use Tests\TestCase;

final class SpecialAdCategoryTest extends TestCase
{
    public function test_recruiting_is_always_employment(): void
    {
        $categories = (new SpecialAdCategoryDetector)->detect(Project::factory()->recruiting()->make());

        $this->assertSame([SpecialAdCategory::Employment], $categories);
    }

    public function test_offers_are_scanned_for_housing_credit_and_politics(): void
    {
        $detector = new SpecialAdCategoryDetector;

        $this->assertContains(SpecialAdCategory::Housing, $detector->detect(Project::factory()->make(['offer_description' => 'Wir vermieten Wohnungen in Graz.'])));
        $this->assertContains(SpecialAdCategory::FinancialProducts, $detector->detect(Project::factory()->make(['offer_description' => 'Günstige Kredite und Ratenkredit für Selbstständige.'])));
        $this->assertContains(SpecialAdCategory::SocialIssuesPolitics, $detector->detect(Project::factory()->make(['offer_description' => 'Kampagne zur Volksabstimmung über den Stadtpark.'])));
        $this->assertSame([], $detector->detect(Project::factory()->make(['offer_description' => 'Natural wine bar with small plates in the old town.'])));
    }

    public function test_the_policy_removes_restricted_options(): void
    {
        $meta = TargetingSpecFactory::minimalSpec()['personas'][0]['meta'];
        $meta['age_min'] = 25;
        $meta['age_max'] = 40;
        $meta['genders'] = [2];
        $meta['geo_locations']['zips'] = [['key' => 'DE:80331', 'name' => '80331']];
        $meta['geo_locations']['custom_locations'] = [['name' => 'Munich', 'latitude' => 48.1, 'longitude' => 11.5, 'radius' => 5, 'distance_unit' => 'kilometer']];
        $meta['exclusions']['interests'] = [['id' => '1', 'name' => 'X', 'validated' => true]];
        $meta['lookalikes'] = [['seed_source' => 'customers', 'percentage_tier' => '1%', 'rationale' => '', 'estimated_seed_size' => 5000, 'seed_size_warning' => false]];

        $result = (new SpecialAdCategoryPolicy)->apply($meta, [SpecialAdCategory::Employment]);

        $this->assertSame([18, 65], [$result['age_min'], $result['age_max']]);
        $this->assertSame([], $result['genders']);
        $this->assertSame([], $result['geo_locations']['zips']);
        $this->assertSame(SpecialAdCategoryPolicy::MIN_RADIUS_KM, $result['geo_locations']['custom_locations'][0]['radius']);
        $this->assertSame([], $result['exclusions']['interests']);
        $this->assertSame([], $result['lookalikes']);
        $this->assertNotEmpty($result['restrictions_applied']);
    }

    public function test_without_categories_nothing_changes(): void
    {
        $meta = TargetingSpecFactory::minimalSpec()['personas'][0]['meta'];

        $this->assertSame($meta, (new SpecialAdCategoryPolicy)->apply($meta, []));
    }
}
