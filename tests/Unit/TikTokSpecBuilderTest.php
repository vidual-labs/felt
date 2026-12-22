<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Data\TikTokOption;
use App\Enums\Platform;
use App\Enums\Reach;
use App\Enums\SpecialAdCategory;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;
use App\Support\ArrayReader;
use App\Targeting\Drafts\TikTokDraft;
use App\Targeting\SensitiveAttributeGuard;
use App\Targeting\TikTokOptionValidator;
use App\Targeting\TikTokSpecBuilder;
use App\Targeting\UnvalidatedInterestException;
use App\Targeting\WarningBag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TikTokSpecBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function builder(): TikTokSpecBuilder
    {
        return $this->app->make(TikTokSpecBuilder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function draft(array $overrides = []): TikTokDraft
    {
        return TikTokDraft::read(new ArrayReader(array_merge([
            'interest_terms' => ['Wine', 'Drink', 'Religion & Spirituality', 'Weinbar-Szene'],
            'video_interaction_terms' => ['Food & Drink'],
            'creator_interaction_terms' => ['Food & Drink', 'Nightlife & Parties'],
            'targeting_expansion' => ['enabled' => false, 'rationale' => 'Already broad.'],
            'rationale' => 'Wine lovers in Munich.',
        ], $overrides)));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function meta(array $overrides = []): array
    {
        return array_merge(['age_min' => 25, 'age_max' => 44, 'genders' => [], 'exclusions' => ['custom_audiences' => []]], $overrides);
    }

    /**
     * @param  list<array<string, mixed>>  $warnings
     * @return list<string>
     */
    private function codes(array $warnings): array
    {
        return array_map(static fn (array $w): string => $w['code']->value, $warnings);
    }

    public function test_every_option_is_validated_and_unknown_or_sensitive_terms_are_removed(): void
    {
        $project = Project::factory()->make();
        $persona = Persona::factory()->make(['public_id' => 'persona-1']);
        $warnings = new WarningBag;

        $tiktok = $this->builder()->build($project, $persona, $this->draft(), $this->meta(), $warnings);

        TikTokOptionValidator::assertAllValidated($tiktok);
        $this->assertSame(['Wine', 'Drinks'], array_column($tiktok['interests'], 'name'));
        $this->assertSame(['exact', 'replaced'], array_column($tiktok['interests'], 'match'));
        $this->assertSame(['Food & Drink'], array_column($tiktok['video_interactions']['categories'], 'name'));
        $this->assertSame(['video_interaction'], array_column($tiktok['video_interactions']['categories'], 'type'));
        $this->assertSame(['Food & Drink', 'Nightlife & Parties'], array_column($tiktok['creator_interactions']['categories'], 'name'));
        // The same category name is a different option per scene.
        $this->assertNotSame($tiktok['video_interactions']['categories'][0]['id'], $tiktok['creator_interactions']['categories'][0]['id']);
        $this->assertSame(['AGE_25_34', 'AGE_35_44'], $tiktok['age_groups']);
        $this->assertSame('GENDER_UNLIMITED', $tiktok['gender']);
        $this->assertSame(['German'], array_column($tiktok['languages'], 'name'));
        $this->assertSame([], $tiktok['excluded_custom_audiences']);
        $this->assertSame(['lower' => null, 'upper' => null, 'status' => 'unavailable'], $tiktok['audience_size']);

        $codes = $this->codes($warnings->all());
        $this->assertContains(WarningCode::TikTokOptionReplaced->value, $codes);
        $this->assertContains(WarningCode::TikTokOptionDropped->value, $codes);
        $this->assertContains(WarningCode::SensitiveAttributeExcluded->value, $codes);
        foreach ($warnings->all() as $warning) {
            $this->assertSame(Platform::TikTok, $warning['platform']);
        }
    }

    public function test_a_single_meta_gender_and_the_customer_list_exclusion_carry_over(): void
    {
        $tiktok = $this->builder()->build(
            Project::factory()->make(),
            Persona::factory()->make(['public_id' => 'p']),
            $this->draft(),
            $this->meta(['genders' => [2], 'exclusions' => ['custom_audiences' => ['Customer list of existing customers']]]),
            new WarningBag,
        );

        $this->assertSame('GENDER_FEMALE', $tiktok['gender']);
        $this->assertCount(1, $tiktok['excluded_custom_audiences']);
        $this->assertStringContainsString('all-customers', $tiktok['excluded_custom_audiences'][0]);
    }

    public function test_a_radius_uses_the_city_and_unknown_places_or_postal_codes_fall_back_to_the_country(): void
    {
        $persona = Persona::factory()->make(['public_id' => 'p']);

        $warnings = new WarningBag;
        $tiktok = $this->builder()->build(Project::factory()->make(), $persona, $this->draft(), $this->meta(), $warnings);
        $this->assertSame(['München'], array_column($tiktok['locations'], 'name'));
        $this->assertSame(['city'], array_column($tiktok['locations'], 'type'));
        $this->assertStringContainsString('no radius targeting', $tiktok['restrictions_applied'][0]);
        $this->assertNotContains(WarningCode::TikTokLocationUnresolved->value, $this->codes($warnings->all()));

        $warnings = new WarningBag;
        $project = Project::factory()->make(['regions' => [
            ['type' => 'city', 'label' => 'Kleinkleckersdorf', 'country' => 'DE'],
            ['type' => 'postal_codes', 'label' => 'Postal codes 80331–80339', 'country' => 'DE', 'postal_codes' => ['80331', '80339']],
            ['type' => 'region', 'label' => 'Bayern', 'country' => 'DE'],
        ]]);
        $tiktok = $this->builder()->build($project, $persona, $this->draft(), $this->meta(), $warnings);
        $this->assertSame(['Germany', 'Bayern'], array_column($tiktok['locations'], 'name'));
        $this->assertCount(2, $tiktok['unresolved_locations']);
        $unresolved = array_values(array_filter($warnings->all(), static fn (array $w): bool => $w['code'] === WarningCode::TikTokLocationUnresolved));
        $this->assertCount(2, $unresolved);
        $this->assertStringContainsString('no postal code targeting', $unresolved[1]['message'].$unresolved[0]['message']);
    }

    public function test_a_place_in_another_country_is_not_used(): void
    {
        $targeting = new class implements TikTokTargeting
        {
            public function isFake(): bool
            {
                return true;
            }

            public function interestCategories(): array
            {
                return [];
            }

            public function actionCategories(string $type): array
            {
                return [];
            }

            public function locations(): array
            {
                return [new TikTokOption('1', 'Frankfurt', 'city', 'US'), new TikTokOption('2', 'Germany', 'country', 'DE')];
            }

            public function languages(): array
            {
                return [];
            }

            public function audienceSize(array $criteria): ?array
            {
                return null;
            }
        };
        $builder = new TikTokSpecBuilder(new TikTokOptionValidator($targeting, new SensitiveAttributeGuard), $targeting);
        $project = Project::factory()->make(['regions' => [['type' => 'city', 'label' => 'Frankfurt', 'country' => 'DE']]]);

        $tiktok = $builder->build($project, Persona::factory()->make(['public_id' => 'p']), $this->draft(), $this->meta(), new WarningBag);

        $this->assertSame(['2'], array_column($tiktok['locations'], 'id'));
        $this->assertSame(['Frankfurt, DE'], $tiktok['unresolved_locations']);
        $this->assertSame([], $tiktok['languages']);
    }

    public function test_restricting_special_ad_categories_open_age_and_gender(): void
    {
        $builder = $this->builder();
        $tiktok = $builder->build(Project::factory()->make(), Persona::factory()->make(['public_id' => 'p']), $this->draft(), $this->meta(['genders' => [1]]), new WarningBag);

        $restricted = $builder->applyCategories($tiktok, [SpecialAdCategory::Housing]);
        $this->assertSame(array_keys(TikTokSpecBuilder::AGE_GROUPS), $restricted['age_groups']);
        $this->assertSame('GENDER_UNLIMITED', $restricted['gender']);
        $notes = implode(' ', $restricted['restrictions_applied']);
        $this->assertStringContainsString('Age groups widened', $notes);
        $this->assertStringContainsString('Gender targeting removed', $notes);
        $this->assertStringContainsString('(Housing)', $notes);

        // Political ads are handled by skipping TikTok altogether; the block itself is left alone.
        $this->assertSame($tiktok, $builder->applyCategories($tiktok, [SpecialAdCategory::SocialIssuesPolitics]));
    }

    public function test_the_audience_size_is_checked_against_the_tiktok_thresholds(): void
    {
        $persona = Persona::factory()->make(['public_id' => 'p']);
        $builder = $this->builder();
        $tiktok = $builder->build(Project::factory()->make(), $persona, $this->draft(), $this->meta(), new WarningBag);

        // Munich (fake: 600,000 users) narrowed by age and categories: a fine hyperlocal audience.
        $warnings = new WarningBag;
        $size = $builder->checkAudience(Project::factory()->make(), $persona, $tiktok, $warnings);
        $this->assertSame('ok', $size['status']);
        $this->assertGreaterThan($size['lower'], $size['upper']);

        // The same audience is too small for an international campaign.
        $warnings = new WarningBag;
        $size = $builder->checkAudience(Project::factory()->make(['reach' => Reach::International]), $persona, $tiktok, $warnings);
        $this->assertSame('too_small', $size['status']);
        $this->assertSame([WarningCode::AudienceTooSmall->value], $this->codes($warnings->all()));
        $this->assertSame(WarningSeverity::Warning, $warnings->all()[0]['severity']);

        // No locations: no estimate.
        $warnings = new WarningBag;
        $size = $builder->checkAudience(Project::factory()->make(), $persona, ['locations' => []] + $tiktok, $warnings);
        $this->assertSame('unavailable', $size['status']);
        $this->assertSame([WarningCode::ReachUnavailable->value], $this->codes($warnings->all()));
    }

    public function test_api_criteria_combine_the_block(): void
    {
        $tiktok = $this->builder()->build(Project::factory()->make(), Persona::factory()->make(['public_id' => 'p']), $this->draft(), $this->meta(), new WarningBag);

        $criteria = TikTokSpecBuilder::toApiCriteria($tiktok);

        $this->assertSame(['990623'], $criteria['location_ids']);
        $this->assertSame(['de'], $criteria['languages']);
        $this->assertSame(['AGE_25_34', 'AGE_35_44'], $criteria['age_groups']);
        $this->assertSame(array_column($tiktok['interests'], 'id'), $criteria['interest_category_ids']);
        $this->assertSame(['VIDEO_RELATED', 'CREATOR_RELATED'], array_column($criteria['actions'], 'scene'));
        $this->assertSame(['FOLLOWING', 'VIEW_HOMEPAGE'], $criteria['actions'][1]['user_actions']);
        $this->assertSame(15, $criteria['actions'][0]['period_days']);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('ageRanges')]
    public function test_age_ranges_map_to_tiktok_age_groups(int $min, int $max, array $expected): void
    {
        $this->assertSame($expected, TikTokSpecBuilder::ageGroups($min, $max));
    }

    /**
     * @return array<string, array{int, int, list<string>}>
     */
    public static function ageRanges(): array
    {
        return [
            'all adults' => [18, 65, ['AGE_18_24', 'AGE_25_34', 'AGE_35_44', 'AGE_45_54', 'AGE_55_100']],
            'young' => [18, 30, ['AGE_18_24', 'AGE_25_34']],
            'middle' => [28, 50, ['AGE_25_34', 'AGE_35_44', 'AGE_45_54']],
            'older, 65 means 65+' => [55, 65, ['AGE_55_100']],
            'under 18 is clamped' => [13, 20, ['AGE_18_24']],
        ];
    }

    public function test_unvalidated_options_are_refused(): void
    {
        $this->expectException(UnvalidatedInterestException::class);
        TikTokOptionValidator::assertAllValidated([
            'interests' => [],
            'video_interactions' => ['categories' => [['id' => '1', 'name' => 'Made up', 'validated' => false]]],
        ]);
    }
}
