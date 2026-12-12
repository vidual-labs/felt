<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DataClassification;
use App\Enums\ProjectStatus;
use App\Livewire\Projects\Show;
use App\Llm\Clients\FakeLlm;
use App\Llm\LlmRouter;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\SpyLlm;
use Tests\TestCase;

/**
 * client_confidential data must never reach the cloud model, end to end.
 */
final class ConfidentialDataTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'Margin on private events is 62 percent; top client is Bavarian Bank AG.';

    public function test_the_confidential_briefing_only_reaches_the_local_model(): void
    {
        $cloud = new SpyLlm(new FakeLlm(cloud: true));
        $local = new SpyLlm(new FakeLlm(cloud: false));
        $this->app->instance(LlmRouter::class, new LlmRouter($cloud, $local));

        $this->actingAs(User::factory()->create());
        $project = Project::factory()->withConfidentialNotes(self::SECRET)->create();

        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $this->assertSame(ProjectStatus::Ready, $project->refresh()->status, (string) $project->last_error);

        // The cloud model did real work, but only on public data and never saw the briefing.
        $this->assertNotEmpty($cloud->requests);
        foreach ($cloud->requests as $request) {
            $this->assertSame(DataClassification::Public, $request->classification, $request->purpose);
            $haystack = $request->system.$request->prompt.json_encode($request->context);
            $this->assertStringNotContainsString('Bavarian Bank', $haystack, "Leaked into cloud request [{$request->purpose}].");
            $this->assertStringNotContainsString('62 percent', $haystack);
        }

        // The local model refined the personas with the briefing and drafted their targeting.
        $localPurposes = array_map(static fn ($r) => $r->purpose, $local->requests);
        $this->assertContains('persona_refinement', $localPurposes);
        $this->assertContains('targeting_draft', $localPurposes);
        foreach ($local->requests as $request) {
            $this->assertSame(DataClassification::ClientConfidential, $request->classification);
        }

        // The briefing is stored as a confidential signal and refined attributes are marked.
        $this->assertTrue($project->signals()->where('classification', DataClassification::ClientConfidential)->exists());
        $spec = $project->latestSpec;
        $this->assertNotNull($spec);
        $this->assertContains('client_confidential', array_column($spec->spec['personas'], 'classification'));
    }

    public function test_without_a_local_model_the_briefing_is_left_out_with_a_warning(): void
    {
        // Live cloud model, but no local model configured: the fake local model must not invent briefing attributes.
        $cloud = new SpyLlm(new FakeLlm(cloud: true), reportsFake: false);
        $local = new SpyLlm(new FakeLlm(cloud: false));
        $this->app->instance(LlmRouter::class, new LlmRouter($cloud, $local));

        $this->actingAs(User::factory()->create());
        $project = Project::factory()->withConfidentialNotes(self::SECRET)->create();

        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $this->assertSame(ProjectStatus::Ready, $project->refresh()->status, (string) $project->last_error);

        $this->assertSame([], $local->requests);
        foreach ($cloud->requests as $request) {
            $this->assertStringNotContainsString('Bavarian Bank', $request->system.$request->prompt.json_encode($request->context));
        }
        $this->assertFalse($project->signals()->where('classification', DataClassification::ClientConfidential)->exists());
        $this->assertContains('briefing_not_used', array_column($project->latestSpec?->spec['warnings'] ?? [], 'code'));
    }

    public function test_exclusions_from_a_confidential_negative_persona_mark_the_personas_using_them(): void
    {
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();
        $component = Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $negative = $project->personas()->get()->first(static fn ($p): bool => $p->isNegative());
        $this->assertNotNull($negative);
        $negative->personaAttributes()->firstOrFail()->update(['classification' => DataClassification::ClientConfidential]);

        $component->call('buildSpec');

        $spec = $project->refresh()->latestSpec;
        $this->assertSame(2, $spec?->version, (string) $project->last_error);
        foreach ($spec->spec['personas'] as $entry) {
            $this->assertSame('client_confidential', $entry['classification'], $entry['name']);
        }
    }

    public function test_the_briefing_is_encrypted_at_rest(): void
    {
        $project = Project::factory()->withConfidentialNotes(self::SECRET)->create();

        $raw = DB::table('projects')->where('id', $project->id)->value('confidential_notes');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('Bavarian Bank', $raw);
        $this->assertSame(self::SECRET, $project->refresh()->confidential_notes);
    }

    public function test_projects_without_a_briefing_never_call_the_local_model_with_confidential_data(): void
    {
        $cloud = new SpyLlm(new FakeLlm(cloud: true));
        $local = new SpyLlm(new FakeLlm(cloud: false));
        $this->app->instance(LlmRouter::class, new LlmRouter($cloud, $local));

        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');

        $this->assertSame([], $local->requests);
        $spec = $project->refresh()->latestSpec;
        $this->assertNotNull($spec);
        $this->assertSame(['public'], array_values(array_unique(array_column($spec->spec['personas'], 'classification'))));
    }
}
