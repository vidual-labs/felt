<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Data\LinkedInEntity;
use App\Enums\Platform;
use App\Enums\Reach;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;
use App\Support\ArrayReader;
use App\Targeting\Drafts\LinkedInDraft;
use App\Targeting\LinkedInOptionValidator;
use App\Targeting\LinkedInSpecBuilder;
use App\Targeting\SensitiveAttributeGuard;
use App\Targeting\WarningBag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LinkedInSpecBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function builder(): LinkedInSpecBuilder
    {
        return $this->app->make(LinkedInSpecBuilder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function draft(array $overrides = []): LinkedInDraft
    {
        return LinkedInDraft::read(new ArrayReader(array_merge([
            'job_title_terms' => ['Head of Logistics', 'Logistics Director', 'Intralogistik-Verantwortlicher'],
            'skill_terms' => ['Warehouse Management'],
            'industry_terms' => ['Machinery Manufacturing', 'Religious Institutions'],
            'job_function_terms' => ['Operations'],
            'seniority_terms' => ['Director'],
            'company_size_terms' => ['51-200 employees'],
            'exclusion_title_terms' => ['Student', 'Head of Logistics'],
            'audience_expansion' => ['enabled' => false, 'rationale' => 'Narrow B2B audience.'],
            'rationale' => 'Logistics decision makers.',
        ], $overrides)));
    }

    /**
     * @param  list<array<string, mixed>>  $warnings
     * @return list<string>
     */
    private function codes(array $warnings): array
    {
        return array_map(static fn (array $w): string => $w['code']->value, $warnings);
    }

    public function test_every_entity_is_validated_and_unknown_or_sensitive_terms_are_removed(): void
    {
        $project = Project::factory()->b2bComplex()->make(['language' => 'de']);
        $persona = Persona::factory()->make(['public_id' => 'persona-1']);
        $warnings = new WarningBag;

        $linkedin = $this->builder()->build($project, $persona, $this->draft(), $warnings);

        LinkedInOptionValidator::assertAllValidated($linkedin);
        $this->assertContains('Head of Logistics', array_column($linkedin['job_titles'], 'name'));
        $this->assertNotContains('Intralogistik-Verantwortlicher', array_column($linkedin['job_titles'], 'name'));
        $this->assertSame(['Machinery Manufacturing'], array_column($linkedin['industries'], 'name'));
        $this->assertSame(['Germany', 'Austria', 'Switzerland'], array_column($linkedin['locations'], 'name'));
        $this->assertSame(['German'], array_column($linkedin['interface_locales'], 'name'));
        $this->assertSame(['51-200 employees'], array_column($linkedin['company_sizes'], 'name'));
        $this->assertSame(['audience_expansion' => ['enabled' => false, 'rationale' => 'Narrow B2B audience.']], array_intersect_key($linkedin, ['audience_expansion' => true]));
        $this->assertSame(['total' => null, 'status' => 'unavailable'], $linkedin['audience_count']);

        // A title the persona targets is never also excluded.
        $this->assertSame(['Student'], array_column($linkedin['exclusions'], 'name'));

        $codes = $this->codes($warnings->all());
        $this->assertContains(WarningCode::LinkedInOptionDropped->value, $codes);
        $this->assertContains(WarningCode::SensitiveAttributeExcluded->value, $codes);
        foreach ($warnings->all() as $warning) {
            $this->assertSame(Platform::LinkedIn, $warning['platform']);
        }
    }

    public function test_a_radius_uses_the_city_and_says_so(): void
    {
        $project = Project::factory()->make();
        $persona = Persona::factory()->make(['public_id' => 'persona-1']);
        $warnings = new WarningBag;

        $linkedin = $this->builder()->build($project, $persona, $this->draft(), $warnings);

        $this->assertSame(['Munich, Bavaria, Germany'], array_column($linkedin['locations'], 'name'));
        $this->assertSame([], $linkedin['unresolved_locations']);
        $this->assertStringContainsString('no radius targeting', $linkedin['restrictions_applied'][0]);
        $this->assertNotContains(WarningCode::LinkedInLocationUnresolved->value, $this->codes($warnings->all()));
    }

    public function test_unknown_places_and_postal_codes_fall_back_to_the_country_with_a_warning(): void
    {
        $project = Project::factory()->make(['regions' => [
            ['type' => 'city', 'label' => 'Kleinkleckersdorf', 'country' => 'DE'],
            ['type' => 'postal_codes', 'label' => 'Postal codes 80331–80339', 'country' => 'DE', 'postal_codes' => ['80331', '80339']],
        ]]);
        $persona = Persona::factory()->make(['public_id' => 'persona-1']);
        $warnings = new WarningBag;

        $linkedin = $this->builder()->build($project, $persona, $this->draft(), $warnings);

        $this->assertSame(['Germany'], array_column($linkedin['locations'], 'name'));
        $this->assertCount(2, $linkedin['unresolved_locations']);
        $unresolved = array_filter($warnings->all(), static fn (array $w): bool => $w['code'] === WarningCode::LinkedInLocationUnresolved);
        $this->assertCount(2, $unresolved);
    }

    public function test_a_place_with_the_same_name_in_another_country_is_not_used(): void
    {
        $targeting = $this->stub(null, ['locations' => [
            new LinkedInEntity('urn:li:geo:1', 'Frankfurt, Kentucky, United States', 'locations'),
            new LinkedInEntity('urn:li:geo:2', 'Germany', 'locations'),
        ]]);
        $project = Project::factory()->make(['regions' => [['type' => 'city', 'label' => 'Frankfurt', 'country' => 'DE']]]);
        $warnings = new WarningBag;

        $linkedin = $this->builderWith($targeting)->build($project, Persona::factory()->make(['public_id' => 'p']), $this->draft(), $warnings);

        $this->assertSame(['urn:li:geo:2'], array_column($linkedin['locations'], 'urn'));
        $this->assertSame(['Frankfurt, DE'], $linkedin['unresolved_locations']);
    }

    public function test_exclusions_from_the_negative_persona_never_remove_targeted_entities(): void
    {
        $project = Project::factory()->b2bComplex()->make();
        $persona = Persona::factory()->make(['public_id' => 'persona-1']);
        $negative = Persona::factory()->make(['public_id' => 'persona-neg']);
        $warnings = new WarningBag;

        $linkedin = $this->builder()->build($project, $persona, $this->draft(['exclusion_title_terms' => []]), $warnings);
        $contributions = $this->builder()->exclusionContributions($negative, $this->draft([
            'job_title_terms' => ['Intern', 'Head of Logistics'],
            'exclusion_title_terms' => ['Student'],
            'industry_terms' => ['Higher Education'],
        ]), $warnings);

        $merged = $this->builder()->applyExclusions($linkedin, $contributions);

        $names = array_column($merged['exclusions'], 'name');
        $this->assertContains('Intern', $names);
        $this->assertContains('Student', $names);
        $this->assertNotContains('Head of Logistics', $names);
        LinkedInOptionValidator::assertAllValidated($merged);
    }

    public function test_api_criteria_combine_the_role_facets_and_narrow_with_the_others(): void
    {
        $entity = static fn (string $urn, string $facet): array => ['urn' => $urn, 'name' => $urn, 'facet' => $facet, 'validated' => true];

        $criteria = LinkedInSpecBuilder::toApiCriteria([
            'locations' => [$entity('urn:li:geo:1', 'locations')],
            'interface_locales' => [],
            'job_titles' => [$entity('urn:li:title:1', 'titles')],
            'skills' => [$entity('urn:li:skill:1', 'skills')],
            'job_functions' => [],
            'seniorities' => [$entity('urn:li:seniority:7', 'seniorities')],
            'industries' => [],
            'company_sizes' => [$entity('urn:li:staffCountRange:(51,200)', 'staffCountRanges')],
            'exclusions' => [$entity('urn:li:title:9', 'titles'), $entity('urn:li:industry:3', 'industries')],
        ]);

        $this->assertSame([
            ['locations' => ['urn:li:geo:1']],
            ['titles' => ['urn:li:title:1'], 'skills' => ['urn:li:skill:1']],
            ['seniorities' => ['urn:li:seniority:7']],
            ['staffCountRanges' => ['urn:li:staffCountRange:(51,200)']],
        ], $criteria['include']);
        $this->assertSame(['titles' => ['urn:li:title:9'], 'industries' => ['urn:li:industry:3']], $criteria['exclude']);
    }

    /**
     * @return iterable<string, array{int|null, string, WarningSeverity|null, WarningCode}>
     */
    public static function audienceCases(): iterable
    {
        yield 'below the LinkedIn minimum' => [200, 'too_small', WarningSeverity::Critical, WarningCode::AudienceTooSmall];
        yield 'below the DACH minimum' => [10_000, 'too_small', WarningSeverity::Warning, WarningCode::AudienceTooSmall];
        yield 'within range' => [150_000, 'ok', null, WarningCode::AudienceTooSmall];
        yield 'above the DACH maximum' => [50_000_000, 'too_broad', WarningSeverity::Warning, WarningCode::AudienceTooBroad];
        yield 'no count' => [null, 'unavailable', WarningSeverity::Info, WarningCode::ReachUnavailable];
    }

    #[DataProvider('audienceCases')]
    public function test_audience_counts_are_checked_against_the_reach_thresholds(?int $count, string $status, ?WarningSeverity $severity, WarningCode $code): void
    {
        $project = Project::factory()->b2bComplex()->make(['reach' => Reach::Dach]);
        $warnings = new WarningBag;
        $linkedin = ['locations' => [['urn' => 'urn:li:geo:1', 'name' => 'Germany', 'facet' => 'locations', 'validated' => true]], 'exclusions' => []];

        $result = $this->builderWith($this->stub($count))->checkAudience($project, Persona::factory()->make(['public_id' => 'p']), $linkedin, $warnings);

        $this->assertSame(['total' => $count, 'status' => $status], $result);
        if ($severity === null) {
            $this->assertSame([], $warnings->all());

            return;
        }
        $this->assertCount(1, $warnings->all());
        $this->assertSame($code, $warnings->all()[0]['code']);
        $this->assertSame($severity, $warnings->all()[0]['severity']);
        $this->assertSame(Platform::LinkedIn, $warnings->all()[0]['platform']);
    }

    private function builderWith(LinkedInTargeting $targeting): LinkedInSpecBuilder
    {
        return new LinkedInSpecBuilder(new LinkedInOptionValidator($targeting, new SensitiveAttributeGuard), $targeting);
    }

    /** @param array<string, list<LinkedInEntity>> $search */
    private function stub(?int $count, array $search = []): LinkedInTargeting
    {
        return new class($count, $search) implements LinkedInTargeting
        {
            /** @param array<string, list<LinkedInEntity>> $search */
            public function __construct(private readonly ?int $count, private readonly array $search) {}

            public function isFake(): bool
            {
                return true;
            }

            public function search(string $facet, string $query, int $limit = 10): array
            {
                return $this->search[$facet] ?? [];
            }

            public function entities(string $facet): array
            {
                return [];
            }

            public function audienceCount(array $criteria): ?int
            {
                return $this->count;
            }
        };
    }
}
