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
use App\Targeting\PlatformRecommender;
use App\Targeting\SpecSchemaValidator;
use App\Targeting\TikTokOptionValidator;
use App\Targeting\TikTokSpecBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TikTok targeting is built for consumer, non-profit and recruiting projects, always as a secondary platform,
 * with every category validated.
 */
final class TikTokTargetingTest extends TestCase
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

    public function test_b2c_projects_get_validated_tiktok_targeting_as_a_secondary_platform(): void
    {
        $project = Project::factory()->create();
        $spec = $this->runPipeline($project);

        $this->assertSame('4.0.0', $spec['schema_version']);
        $this->assertSame([], app(SpecSchemaValidator::class)->errors($spec));
        $this->assertSame('fake', $spec['provenance']['connectors']['tiktok_targeting']);

        $positives = array_values(array_filter($spec['personas'], static fn (array $p): bool => ! $p['is_negative']));
        $negative = array_values(array_filter($spec['personas'], static fn (array $p): bool => $p['is_negative']))[0];
        $this->assertNull($negative['tiktok']);

        $interestSets = [];
        foreach ($positives as $entry) {
            $this->assertNotSame('tiktok', $entry['primary_platform']);
            $tiktok = $entry['tiktok'];
            $this->assertIsArray($tiktok);
            TikTokOptionValidator::assertAllValidated($tiktok);

            // The 10 km radius around Munich becomes the city, with a note; the language is the project's.
            $this->assertSame(['990623'], array_column($tiktok['locations'], 'id'));
            $this->assertStringContainsString('no radius targeting', implode(' ', $tiktok['restrictions_applied']));
            $this->assertSame(['de'], array_column($tiktok['languages'], 'id'));

            // Age and gender follow the persona's Meta block.
            $this->assertSame(TikTokSpecBuilder::ageGroups($entry['meta']['age_min'], $entry['meta']['age_max']), $tiktok['age_groups']);
            $this->assertSame('GENDER_UNLIMITED', $tiktok['gender']);

            foreach (array_merge($tiktok['interests'], $tiktok['video_interactions']['categories'], $tiktok['creator_interactions']['categories']) as $option) {
                $this->assertStringStartsWith('990', $option['id']);
            }
            $this->assertSame(['WATCHED_TO_END', 'LIKED', 'COMMENTED', 'SHARED'], $tiktok['video_interactions']['user_actions']);
            $this->assertIsInt($tiktok['audience_size']['upper']);
            $this->assertNotSame('unavailable', $tiktok['audience_size']['status']);

            // A sales project excludes existing customers on TikTok as on Meta.
            $this->assertSame($entry['meta']['exclusions']['custom_audiences'] !== [], $tiktok['excluded_custom_audiences'] !== []);
            $interestSets[] = array_column($tiktok['interests'], 'name');
        }
        $this->assertGreaterThan(1, count(array_unique(array_map('serialize', $interestSets))), 'Personas get different TikTok audiences.');

        // The fake model's near miss is replaced and its invented category dropped, with warnings.
        $codes = $project->warnings()->pluck('code')->map(fn ($c) => $c->value)->all();
        $this->assertContains(WarningCode::TikTokOptionReplaced->value, $codes);
        $this->assertContains(WarningCode::TikTokOptionDropped->value, $codes);
        $replaced = $project->warnings()->where('code', WarningCode::TikTokOptionReplaced)->firstOrFail();
        $this->assertSame(Platform::TikTok, $replaced->platform);
        $this->assertStringContainsString('"Drink" is not a TikTok interest category; replaced by the closest real option "Drinks"', $replaced->message);

        Livewire::test(Show::class, ['project' => $project])->set('tab', 'targeting')
            ->assertSee('TikTok')
            ->assertSee('secondary platform')
            ->assertSee('validated via TikTok targeting');
        $this->get(route('projects.report', $project))->assertOk()->assertSee('TikTok (secondary)', false);
    }

    public function test_b2b_projects_without_recruiting_get_no_tiktok_block(): void
    {
        $spec = $this->runPipeline(Project::factory()->b2bComplex()->create());

        foreach ($spec['personas'] as $entry) {
            $this->assertNull($entry['tiktok']);
        }
        $this->assertNotContains('tiktok', array_column($spec['warnings'], 'platform'));
    }

    public function test_recruiting_gets_tiktok_for_all_adults_and_all_genders(): void
    {
        $spec = $this->runPipeline(Project::factory()->recruiting()->create());

        $positives = array_filter($spec['personas'], static fn (array $p): bool => ! $p['is_negative']);
        foreach ($positives as $entry) {
            $tiktok = $entry['tiktok'];
            $this->assertIsArray($tiktok);
            $this->assertSame('meta', $entry['primary_platform']);
            $this->assertSame(array_keys(TikTokSpecBuilder::AGE_GROUPS), $tiktok['age_groups']);
            $this->assertSame('GENDER_UNLIMITED', $tiktok['gender']);
            $this->assertSame(['Leipzig'], array_column($tiktok['locations'], 'name'));
            $this->assertStringContainsString('Declare the special ad category (Employment)', implode(' ', $tiktok['restrictions_applied']));
            $this->assertTrue($tiktok['targeting_expansion']['enabled']);
        }
    }

    public function test_political_projects_get_no_tiktok_because_tiktok_does_not_allow_political_ads(): void
    {
        $project = Project::factory()->create([
            'client_name' => 'Bürgerinitiative Grüne Isar',
            'offer_description' => 'Bürgerinitiative für den Volksentscheid über mehr Radwege in München. Petition unterschreiben, Infostände.',
            'market_relationship' => 'non_profit',
            'campaign_goal' => 'awareness',
        ]);
        $spec = $this->runPipeline($project);

        $this->assertContains('ISSUES_ELECTIONS_POLITICS', $spec['special_ad_categories']);
        foreach ($spec['personas'] as $entry) {
            $this->assertNull($entry['tiktok']);
        }
        $notAllowed = $project->warnings()->where('code', WarningCode::TikTokNotAllowed)->get();
        $this->assertCount(1, $notAllowed);
        $this->assertSame(Platform::TikTok, $notAllowed->firstOrFail()->platform);
    }

    public function test_a_live_install_without_tiktok_access_skips_tiktok_and_says_so(): void
    {
        // Meta is live, TikTok has no keys: the fake TikTok catalogue must not reach a client spec.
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

        $project = Project::factory()->create();
        $spec = $this->runPipeline($project);

        foreach ($spec['personas'] as $entry) {
            $this->assertNull($entry['tiktok']);
        }
        $notConfigured = $project->warnings()->where('code', WarningCode::TikTokNotConfigured)->get();
        $this->assertCount(1, $notConfigured);
        $this->assertSame(Platform::TikTok, $notConfigured->firstOrFail()->platform);
    }

    public function test_tiktok_follows_the_market_relationship_and_recruiting(): void
    {
        $recommender = new PlatformRecommender;

        $this->assertTrue($recommender->includesTikTok(Project::factory()->make()));
        $this->assertTrue($recommender->includesTikTok(Project::factory()->make(['market_relationship' => 'b2b2c'])));
        $this->assertTrue($recommender->includesTikTok(Project::factory()->make(['market_relationship' => 'non_profit'])));
        $this->assertFalse($recommender->includesTikTok(Project::factory()->b2bComplex()->make()));
        $this->assertFalse($recommender->includesTikTok(Project::factory()->b2bComplex()->make(['market_relationship' => 'b2g'])));
        $this->assertTrue($recommender->includesTikTok(Project::factory()->b2bComplex()->make(['campaign_goal' => 'recruiting'])));
    }
}
