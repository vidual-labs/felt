<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EvidenceLevel;
use App\Enums\PersonaType;
use App\Enums\ProjectStatus;
use App\Enums\SourceStatus;
use App\Enums\WarningCode;
use App\Livewire\Projects\Form;
use App\Livewire\Projects\Index;
use App\Livewire\Projects\Show;
use App\Models\Project;
use App\Models\Signal;
use App\Models\User;
use App\Targeting\MetaInterestValidator;
use App\Targeting\SpecSchemaValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Main flow on fakes: create project ► research ► personas ► validated spec ► exports.
 */
final class ProjectFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_an_operator_creates_a_project_with_the_form(): void
    {
        Livewire::test(Form::class)
            ->set('client_name', 'Weinbar Kellerkind')
            ->set('website', 'https://kellerkind.example')
            ->set('offer_description', 'Natural wine bar with small plates and tastings in Munich Haidhausen.')
            ->set('language', 'de')
            ->set('regions', [['type' => 'radius', 'label' => 'München', 'country' => 'DE', 'latitude' => '48.13', 'longitude' => '11.59', 'radius_km' => '8', 'postal_codes' => '']])
            ->set('competitors', [['name' => 'Weinhaus Nord', 'website' => '']])
            ->set('market_relationship', 'b2c')
            ->set('reach', 'hyperlocal')
            ->set('decision_mode', 'impulse')
            ->set('campaign_goal', 'sales')
            ->set('ticket_size', 'low')
            ->call('save')
            ->assertHasNoErrors();

        $project = Project::query()->sole();
        $this->assertSame('Weinbar Kellerkind', $project->client_name);
        $this->assertSame(ProjectStatus::Draft, $project->status);
        $this->assertSame(8, $project->regionList()[0]->radiusKm);
        $this->assertSame('Weinhaus Nord', $project->competitorList()[0]->name);
    }

    public function test_the_form_validates_regions(): void
    {
        Livewire::test(Form::class)
            ->set('client_name', 'X')
            ->set('offer_description', 'Too short')
            ->set('regions', [['type' => 'radius', 'label' => '', 'country' => 'DE', 'latitude' => '', 'longitude' => '', 'radius_km' => '', 'postal_codes' => '']])
            ->call('save')
            ->assertHasErrors(['offer_description', 'regions.0.label', 'regions.0.latitude', 'regions.0.radius_km']);
    }

    public function test_the_full_pipeline_runs_on_fakes_and_produces_a_valid_spec(): void
    {
        $project = Project::factory()->create();

        Livewire::test(Show::class, ['project' => $project])->call('runAll')->assertSet('error', null);

        $project->refresh();
        $this->assertSame(ProjectStatus::Ready, $project->status, (string) $project->last_error);

        // Research: every planned source ran, every signal has a source URL and retrieval time.
        $this->assertTrue($project->sources()->exists());
        $this->assertSame(0, $project->sources()->whereNot('status', SourceStatus::Completed)->count());
        $this->assertTrue($project->sources()->get()->every(fn ($s) => $s->uses_fake));
        $project->signals()->each(function (Signal $signal): void {
            $this->assertNotSame('', $signal->source_url);
            $this->assertNotNull($signal->retrieved_at);
        });

        // Personas: 3–6, exactly one negative, attributes carry evidence and signal links.
        $personas = $project->personas()->with('personaAttributes.signals')->get();
        $this->assertGreaterThanOrEqual(3, $personas->count());
        $this->assertLessThanOrEqual(6, $personas->count());
        $this->assertSame(1, $personas->filter->isNegative()->count());
        foreach ($personas as $persona) {
            foreach ($persona->personaAttributes as $attribute) {
                if ($attribute->evidence_level !== EvidenceLevel::Hypothesis) {
                    $this->assertGreaterThanOrEqual($attribute->evidence_level->minimumSignals(), $attribute->signals->count());
                }
            }
        }

        // Spec: valid against the schema and every Meta interest validated.
        $spec = $project->latestSpec;
        $this->assertNotNull($spec);
        $this->assertSame(1, $spec->version);
        $this->assertSame([], app(SpecSchemaValidator::class)->errors($spec->spec));
        $this->assertTrue($spec->spec['provenance']['uses_fakes']);
        foreach ($spec->spec['personas'] as $entry) {
            if ($entry['meta'] !== null) {
                MetaInterestValidator::assertAllValidated($entry['meta']);
                foreach (array_merge($entry['meta']['interests'], $entry['meta']['behaviors']) as $option) {
                    $this->assertStringStartsWith('990', $option['id']);
                }
            }
        }

        // The negative persona feeds exclusions into the positive personas.
        $negatives = array_values(array_filter($spec->spec['personas'], static fn (array $p): bool => $p['is_negative'] === true));
        $this->assertCount(1, $negatives);
        $negative = $negatives[0];
        $this->assertNull($negative['meta']);
        $this->assertNotNull($negative['exclusion_contributions']);
    }

    public function test_fake_interest_suggestions_produce_replaced_and_dropped_warnings(): void
    {
        $project = Project::factory()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $codes = $project->warnings()->pluck('code')->map(fn ($c) => $c->value)->all();
        $this->assertContains(WarningCode::InterestReplaced->value, $codes);
        $this->assertContains(WarningCode::InterestDropped->value, $codes);
    }

    public function test_complex_b2b_projects_get_buying_center_personas(): void
    {
        $project = Project::factory()->b2bComplex()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $types = $project->personas()->pluck('type')->all();
        $this->assertContains(PersonaType::DecisionMaker, $types);
        $this->assertContains(PersonaType::Gatekeeper, $types);
        $this->assertSame(ProjectStatus::Ready, $project->refresh()->status);
    }

    public function test_recruiting_triggers_the_employment_category_and_excludes_sensitive_interests(): void
    {
        $project = Project::factory()->recruiting()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $this->assertSame(ProjectStatus::Ready, $project->refresh()->status, (string) $project->last_error);
        $spec = $project->latestSpec;
        $this->assertNotNull($spec);
        $this->assertSame(['EMPLOYMENT'], $spec->spec['special_ad_categories']);

        $codes = $project->warnings()->pluck('code')->map(fn ($c) => $c->value)->all();
        $this->assertContains(WarningCode::SpecialAdCategory->value, $codes);
        $this->assertContains(WarningCode::SensitiveAttributeExcluded->value, $codes);

        foreach ($spec->spec['personas'] as $entry) {
            if ($entry['meta'] === null) {
                continue;
            }
            $this->assertSame(18, $entry['meta']['age_min']);
            $this->assertSame([], $entry['meta']['genders']);
            $this->assertSame([], $entry['meta']['lookalikes']);
            $names = array_column($entry['meta']['interests'], 'name');
            $this->assertNotContains("Alzheimer's disease", $names);
            $this->assertSame([], $entry['meta']['exclusions']['custom_audiences'], 'Recruiting is not acquisition: no customer exclusion.');
        }
    }

    public function test_existing_customers_are_excluded_only_from_acquisition_personas(): void
    {
        $project = Project::factory()->create(['campaign_goal' => 'sales', 'market_relationship' => 'b2c']);
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $spec = $project->refresh()->latestSpec;
        $this->assertNotNull($spec, (string) $project->last_error);

        $checked = 0;
        foreach ($spec->spec['personas'] as $entry) {
            if ($entry['meta'] === null || $entry['is_negative']) {
                continue;
            }
            $expected = $entry['type'] === PersonaType::ExistingCustomer->value ? 0 : 1;
            $this->assertCount($expected, $entry['meta']['exclusions']['custom_audiences'], $entry['name']);
            $checked++;
        }
        $this->assertGreaterThan(0, $checked);
    }

    public function test_a_rebuilt_spec_is_a_new_immutable_version(): void
    {
        $project = Project::factory()->create();
        $component = Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $first = $project->refresh()->latestSpec;
        $this->assertNotNull($first);

        $component->call('buildSpec');

        $project->refresh();
        $this->assertSame([2, 1], $project->targetingSpecs()->pluck('version')->all());
        $this->assertEquals($first->spec, $project->targetingSpecs()->where('version', 1)->sole()->spec);

        try {
            $first->update(['version' => 7]);
            $this->fail('Changing the version of a stored spec must be refused.');
        } catch (\LogicException) {
            $this->assertSame(1, $first->refresh()->version);
        }

        $this->expectException(\LogicException::class);
        $first->update(['spec' => ['tampered' => true]]);
    }

    public function test_two_spec_versions_can_be_compared_on_the_targeting_tab(): void
    {
        $project = Project::factory()->create();
        $component = Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $spec = $project->refresh()->latestSpec->spec ?? [];
        $spec['spec_version'] = 2;
        $spec['project']['dimensions']['ticket_size'] = $spec['project']['dimensions']['ticket_size'] === 'high' ? 'low' : 'high';
        $project->targetingSpecs()->create(['version' => 2, 'schema_version' => $spec['schema_version'], 'spec' => $spec]);

        $component->call('refreshStatus')->set('tab', 'targeting')
            ->assertSee('Compare with')
            ->assertDontSee('Changes from v1 to v2')
            ->set('compare', 1)
            ->assertSee('Changes from v1 to v2')
            ->assertSee('Ticket size')
            ->assertSee(route('api.projects.spec.diff', ['project' => $project, 'from' => 1, 'to' => 2]))
            ->set('compare', 2)
            ->assertDontSee('Changes from v2 to v2')
            ->set('compare', 1)
            ->call('buildSpec')
            ->assertSet('compare', 0);
    }

    public function test_steps_cannot_run_out_of_order(): void
    {
        $project = Project::factory()->create();

        Livewire::test(Show::class, ['project' => $project])
            ->call('buildSpec')
            ->assertSet('error', 'Generate personas first: the targeting spec is built per persona.');

        $this->assertSame(ProjectStatus::Draft, $project->refresh()->status);
    }

    public function test_project_pages_render(): void
    {
        $project = Project::factory()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $this->get(route('projects.index'))->assertOk()->assertSee($project->client_name);
        foreach (Show::TABS as $tab) {
            $this->get(route('projects.show', ['project' => $project, 'tab' => $tab]))->assertOk();
        }
        $this->get(route('projects.edit', $project))->assertOk();
        $this->get(route('projects.create'))->assertOk();
        Livewire::test(Index::class)->set('search', 'nomatch')->assertSee('No client matches');
    }

    public function test_exports_json_report_and_pdf(): void
    {
        $project = Project::factory()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $json = $this->get(route('projects.spec.download', $project));
        $json->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8');
        $this->assertStringContainsString('attachment; filename="felt-', (string) $json->headers->get('Content-Disposition'));
        $this->assertSame(1, json_decode((string) $json->getContent(), true)['spec_version']);

        $this->get(route('projects.report', $project))->assertOk()->assertSee('Audience report')->assertSee($project->client_name);

        $pdf = $this->get(route('projects.report.pdf', $project));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }

    public function test_an_older_report_version_does_not_show_personas_it_was_not_built_from(): void
    {
        $project = Project::factory()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $oldName = $project->personas()->firstOrFail()->name;

        Livewire::test(Show::class, ['project' => $project->refresh()])->call('generatePersonas'); // new personas, spec v2
        $this->assertSame(2, $project->targetingSpecs()->count(), (string) $project->last_error);

        $this->get(route('projects.report', ['project' => $project, 'version' => 1]))
            ->assertOk()
            ->assertSee('The personas have been regenerated since version 1')
            ->assertSee($oldName); // still named in the targeting part, which comes from the stored spec
        $this->get(route('projects.report', $project))->assertOk()->assertDontSee('have been regenerated');
    }

    public function test_exports_404_without_a_spec(): void
    {
        $project = Project::factory()->create();

        $this->get(route('projects.spec.download', $project))->assertNotFound();
        $this->get(route('projects.report', $project))->assertNotFound();
    }

    public function test_deleting_a_project_removes_everything(): void
    {
        $project = Project::factory()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        Livewire::test(Show::class, ['project' => $project->refresh()])->call('delete')->assertRedirect(route('projects.index'));

        $this->assertSame(0, Project::query()->count());
        $this->assertSame(0, Signal::query()->count());
    }
}
