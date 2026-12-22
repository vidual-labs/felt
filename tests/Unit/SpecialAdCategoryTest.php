<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\SpecialAdCategory;
use App\Models\Project;
use App\Targeting\SpecialAdCategoryDetector;
use App\Targeting\SpecialAdCategoryPolicy;
use Tests\Support\SpecBlocks;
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

    public function test_german_compounds_and_job_ads_are_detected(): void
    {
        $detect = fn (string $offer): array => (new SpecialAdCategoryDetector)->detect(Project::factory()->make(['campaign_goal' => 'awareness', 'offer_description' => $offer]));

        $this->assertContains(SpecialAdCategory::FinancialProducts, $detect('Privatkredite und Ratenkredite vergleichen'));
        $this->assertContains(SpecialAdCategory::SocialIssuesPolitics, $detect('Bürgermeisterwahl 2026: Informationen zum Kandidaten'));
        $this->assertContains(SpecialAdCategory::Employment, $detect('Stellenangebote in der Pflege, Pflegefachkraft (m/w/d)'));
        $this->assertContains(SpecialAdCategory::Housing, $detect('Neue Mietwohnungen und Eigentumswohnungen in Graz'));
        $this->assertContains(SpecialAdCategory::Housing, $detect('Wir bauen Fertighäuser für Ihr Eigenheim'));
        $this->assertContains(SpecialAdCategory::FinancialProducts, $detect('ETF-Sparplan und Altersvorsorge für Selbständige'));
        $this->assertContains(SpecialAdCategory::FinancialProducts, $detect('Bequeme Ratenzahlung möglich'));
        $this->assertContains(SpecialAdCategory::Employment, $detect('Personalvermittlung für IT-Fachkräfte'));
    }

    public function test_compound_matching_avoids_common_false_positives(): void
    {
        $detect = fn (string $offer): array => (new SpecialAdCategoryDetector)->detect(Project::factory()->make(['campaign_goal' => 'sales', 'offer_description' => $offer]));

        $this->assertSame([], $detect('Große Weinauswahl, akkreditierter Sommelier, Sieger im Wettbewerb 2025.'));
        $this->assertSame([], $detect('Gemütliche Ferienwohnung am See für Urlauber.'));
        $this->assertSame([], $detect('Ambulanter Pflegedienst: unsere Pflegekräfte kommen zu Ihnen.'));
        $this->assertSame([], $detect('Fahrradverleih und Bike rentals am Bodensee.'));
    }

    public function test_the_policy_removes_restricted_options(): void
    {
        $meta = SpecBlocks::meta()->with(
            ageMin: 25,
            ageMax: 40,
            genders: [2],
            geoLocations: [
                'countries' => [],
                'custom_locations' => [['name' => 'Munich', 'latitude' => 48.1, 'longitude' => 11.5, 'radius' => 5, 'distance_unit' => 'kilometer']],
                'zips' => [['key' => 'DE:80331', 'name' => '80331']],
                'unresolved' => [],
            ],
            exclusions: ['interests' => [SpecBlocks::metaOption('1', 'X')], 'behaviors' => [], 'custom_audiences' => ['Existing customers']],
            lookalikes: [['seed_source' => 'customers', 'percentage_tier' => '1%', 'rationale' => '', 'estimated_seed_size' => 5000, 'seed_size_warning' => false]],
        );

        $result = (new SpecialAdCategoryPolicy)->apply($meta, [SpecialAdCategory::Employment]);

        $this->assertSame([18, 65], [$result->ageMin, $result->ageMax]);
        $this->assertSame([], $result->genders);
        $this->assertSame([], $result->geoLocations['zips']);
        $this->assertSame(SpecialAdCategoryPolicy::MIN_RADIUS_KM, $result->geoLocations['custom_locations'][0]['radius'] ?? null);
        $this->assertSame([], $result->exclusions['interests']);
        $this->assertSame(['Existing customers'], $result->exclusions['custom_audiences']);
        $this->assertSame([], $result->lookalikes);
        $this->assertCount(7, $result->restrictionsApplied);
    }

    public function test_without_categories_nothing_changes(): void
    {
        $meta = SpecBlocks::meta();

        $this->assertEquals($meta, (new SpecialAdCategoryPolicy)->apply($meta, []));
    }
}
