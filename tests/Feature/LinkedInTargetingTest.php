<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Data\ReachEstimate;
use App\Connectors\Fake\FakeMetaTargeting;
use App\Enums\Platform;
use App\Enums\ProjectStatus;
use App\Enums\WarningCode;
use App\Livewire\Projects\Show;
use App\Models\Project;
use App\Models\User;
use App\Targeting\LinkedInOptionValidator;
use App\Targeting\PlatformRecommender;
use App\Targeting\SpecSchemaValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * LinkedIn targeting is built for B2B/B2G and recruiting projects, with every entity validated.
 */
final class LinkedInTargetingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    /** @return array<string, mixed> */
    private function runPipeline(Project $project): array
    {
        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $this->assertSame(ProjectStatus::Ready, $project->refresh()->status, (string) $project->last_error);

        return $project->latestSpec->spec ?? [];
    }

    public function test_b2b_projects_get_validated_linkedin_targeting_led_by_linkedin(): void
    {
        $project = Project::factory()->b2bComplex()->create();
        $spec = $this->runPipeline($project);

        $this->assertSame('4.0.0', $spec['schema_version']);
        $this->assertSame([], app(SpecSchemaValidator::class)->errors($spec));

        $positives = array_values(array_filter($spec['personas'], static fn (array $p): bool => ! $p['is_negative']));
        $negative = array_values(array_filter($spec['personas'], static fn (array $p): bool => $p['is_negative']))[0];

        $this->assertNull($negative['linkedin']);
        $contributed = array_column($negative['exclusion_contributions']['linkedin'], 'urn');
        $this->assertNotSame([], $contributed);

        $titleSets = [];
        foreach ($positives as $entry) {
            $this->assertSame('linkedin', $entry['primary_platform']);
            $linkedin = $entry['linkedin'];
            $this->assertIsArray($linkedin);
            LinkedInOptionValidator::assertAllValidated($linkedin);
            $this->assertSame(['Germany', 'Austria', 'Switzerland'], array_column($linkedin['locations'], 'name'));
            $this->assertNotSame([], $linkedin['job_titles']);
            $this->assertIsInt($linkedin['audience_count']['total']);
            foreach (['job_titles', 'skills', 'industries'] as $key) {
                foreach ($linkedin[$key] as $entity) {
                    $this->assertStringContainsString(':990', $entity['urn']);
                }
            }
            // The negative persona's titles are excluded unless the persona targets them itself.
            $targeted = array_column($linkedin['job_titles'], 'urn');
            $this->assertSame([], array_diff(array_diff($contributed, $targeted), array_column($linkedin['exclusions'], 'urn')));
            $titleSets[] = array_column($linkedin['job_titles'], 'name');
        }
        $this->assertGreaterThan(1, count(array_unique(array_map('serialize', $titleSets))), 'Personas get different LinkedIn audiences.');

        $codes = $project->warnings()->pluck('code')->map(fn ($c) => $c->value)->all();
        $this->assertContains(WarningCode::LinkedInOptionDropped->value, $codes);

        Livewire::test(Show::class, ['project' => $project])->set('tab', 'targeting')
            ->assertSee('LinkedIn')
            ->assertSee('Excluded on LinkedIn')
            ->assertSee('validated via LinkedIn targeting');
        $this->get(route('projects.report', $project))->assertOk()->assertSee('LinkedIn ·', false)->assertSee('Excluded on LinkedIn');
    }

    public function test_b2c_sales_projects_get_no_linkedin_block(): void
    {
        $spec = $this->runPipeline(Project::factory()->create());

        foreach ($spec['personas'] as $entry) {
            $this->assertNull($entry['linkedin']);
            $this->assertNotSame('linkedin', $entry['primary_platform']);
            $this->assertSame([], $entry['exclusion_contributions']['linkedin'] ?? []);
        }
        $this->assertNotContains('linkedin', array_column($spec['warnings'], 'platform'));
    }

    public function test_recruiting_gets_linkedin_without_age_or_gender_and_keeps_meta_first_for_b2c(): void
    {
        $spec = $this->runPipeline(Project::factory()->recruiting()->create());

        $positives = array_filter($spec['personas'], static fn (array $p): bool => ! $p['is_negative']);
        foreach ($positives as $entry) {
            $this->assertIsArray($entry['linkedin']);
            $this->assertSame('meta', $entry['primary_platform']);
            $this->assertArrayNotHasKey('age', $entry['linkedin']);
            $this->assertArrayNotHasKey('genders', $entry['linkedin']);
        }
        $linkedInCategory = array_filter($spec['warnings'], static fn (array $w): bool => $w['code'] === WarningCode::SpecialAdCategory->value && $w['platform'] === 'linkedin');
        $this->assertNotSame([], $linkedInCategory);
    }

    public function test_a_live_install_without_linkedin_access_skips_linkedin_and_says_so(): void
    {
        // Meta is live, LinkedIn has no keys: the fake LinkedIn catalogue must not reach a client spec.
        config(['felt.fake_connectors' => false]);
        $this->app->instance(MetaTargeting::class, new class(app(FakeMetaTargeting::class)) implements MetaTargeting
        {
            public function __construct(private readonly FakeMetaTargeting $inner) {}

            public function isFake(): bool
            {
                return false;
            }

            public function search(string $query, string $type, int $limit = 10): array
            {
                return $this->inner->search($query, $type, $limit);
            }

            public function locales(string $languageName): array
            {
                return $this->inner->locales($languageName);
            }

            public function reachEstimate(array $targetingSpec): ?ReachEstimate
            {
                return $this->inner->reachEstimate($targetingSpec);
            }
        });

        $project = Project::factory()->b2bComplex()->create();
        $spec = $this->runPipeline($project);

        foreach ($spec['personas'] as $entry) {
            $this->assertNull($entry['linkedin']);
            $this->assertNotSame('linkedin', $entry['primary_platform']);
        }
        $notConfigured = $project->warnings()->where('code', WarningCode::LinkedInNotConfigured)->get();
        $this->assertCount(1, $notConfigured);
        $this->assertSame(Platform::LinkedIn, $notConfigured->firstOrFail()->platform);
    }

    public function test_the_platform_recommendation_follows_the_dimensions(): void
    {
        $recommender = new PlatformRecommender;

        $b2bLeads = Project::factory()->b2bComplex()->make();
        $this->assertTrue($recommender->includesLinkedIn($b2bLeads));
        $this->assertSame(Platform::LinkedIn, $recommender->primary($b2bLeads));
        $this->assertSame(Platform::Google, $recommender->primary($b2bLeads, withLinkedIn: false));

        $b2bSales = Project::factory()->b2bComplex()->make(['campaign_goal' => 'sales']);
        $this->assertTrue($recommender->includesLinkedIn($b2bSales));
        $this->assertSame(Platform::Google, $recommender->primary($b2bSales));

        $recruiting = Project::factory()->recruiting()->make();
        $this->assertTrue($recommender->includesLinkedIn($recruiting));
        $this->assertSame(Platform::Meta, $recommender->primary($recruiting));

        $b2c = Project::factory()->make();
        $this->assertFalse($recommender->includesLinkedIn($b2c));
        $this->assertSame(Platform::Meta, $recommender->primary($b2c));
    }
}
