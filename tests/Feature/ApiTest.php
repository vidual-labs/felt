<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Projects\Show;
use App\Livewire\Settings\ApiTokens;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

final class ApiTest extends TestCase
{
    use RefreshDatabase;

    private function projectWithSpec(): Project
    {
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();
        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        auth()->logout();
        $this->app['auth']->forgetGuards();

        return $project->refresh();
    }

    private function token(string ...$abilities): string
    {
        return User::factory()->create()->createToken('test', $abilities === [] ? [ApiTokens::ABILITY] : $abilities)->plainTextToken;
    }

    public function test_the_spec_endpoint_requires_a_token(): void
    {
        $project = $this->projectWithSpec();

        $this->getJson("/api/projects/{$project->public_id}/spec")->assertUnauthorized();
        $this->getJson("/api/projects/{$project->public_id}/spec", ['Authorization' => 'Bearer nonsense'])->assertUnauthorized();
    }

    public function test_a_token_without_the_spec_ability_is_forbidden(): void
    {
        $project = $this->projectWithSpec();

        $this->getJson("/api/projects/{$project->public_id}/spec", ['Authorization' => 'Bearer '.$this->token('other:thing')])->assertForbidden();
    }

    public function test_a_valid_token_reads_the_latest_spec(): void
    {
        $project = $this->projectWithSpec();

        $response = $this->getJson("/api/projects/{$project->public_id}/spec", ['Authorization' => 'Bearer '.$this->token()]);

        $response->assertOk()
            ->assertHeader('X-Felt-Spec-Version', '1')
            ->assertJsonPath('schema_version', '4.0.0')
            ->assertJsonPath('project.id', $project->public_id)
            ->assertJsonPath('spec_version', 1);
        $this->assertEquals($project->latestSpec?->spec, $response->json());
    }

    public function test_versions_can_be_requested(): void
    {
        $project = $this->projectWithSpec();
        $auth = ['Authorization' => 'Bearer '.$this->token()];

        $this->getJson("/api/projects/{$project->public_id}/spec?version=1", $auth)->assertOk()->assertJsonPath('spec_version', 1);
        $this->getJson("/api/projects/{$project->public_id}/spec?version=7", $auth)->assertNotFound();
        $this->getJson("/api/projects/{$project->public_id}/spec?version=abc", $auth)->assertUnprocessable();
    }

    public function test_unknown_projects_and_projects_without_spec_return_404(): void
    {
        $auth = ['Authorization' => 'Bearer '.$this->token()];
        $draft = Project::factory()->create();

        $this->getJson('/api/projects/01JUNKNOWNPROJECT0000000000/spec', $auth)->assertNotFound();
        $this->getJson("/api/projects/{$draft->public_id}/spec", $auth)->assertNotFound()->assertJsonPath('message', 'This project has no targeting spec yet.');
    }

    /** Stores v2 as a copy of v1 with another ticket size, so the two versions differ in one place. */
    private function addSecondVersion(Project $project): void
    {
        $spec = $project->latestSpec->spec ?? [];
        $spec['spec_version'] = 2;
        $spec['project']['dimensions']['ticket_size'] = $spec['project']['dimensions']['ticket_size'] === 'high' ? 'low' : 'high';
        $project->targetingSpecs()->create(['version' => 2, 'schema_version' => $spec['schema_version'], 'spec' => $spec]);
    }

    public function test_the_diff_endpoint_compares_the_latest_version_with_the_one_before(): void
    {
        $project = $this->projectWithSpec();
        $auth = ['Authorization' => 'Bearer '.$this->token()];
        $url = "/api/projects/{$project->public_id}/spec/diff";

        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url, $auth)->assertNotFound()->assertJsonPath('message', 'There is no version before v1 to compare with.');

        $this->addSecondVersion($project);

        $this->getJson($url, $auth)
            ->assertOk()
            ->assertJsonPath('project.id', $project->public_id)
            ->assertJsonPath('from.version', 1)
            ->assertJsonPath('to.version', 2)
            ->assertJsonPath('summary.has_changes', true)
            ->assertJsonPath('summary.personas_changed', 0)
            ->assertJsonPath('project_changes.0.field', 'ticket_size')
            ->assertJsonPath('personas.0.status', 'unchanged');

        $this->getJson($url.'?from=2&to=1', $auth)
            ->assertOk()
            ->assertJsonPath('from.version', 2)
            ->assertJsonPath('to.version', 1)
            ->assertJsonPath('project_changes.0.field', 'ticket_size');
    }

    public function test_the_diff_endpoint_validates_versions(): void
    {
        $project = $this->projectWithSpec();
        $this->addSecondVersion($project);
        $auth = ['Authorization' => 'Bearer '.$this->token()];
        $url = "/api/projects/{$project->public_id}/spec/diff";

        $this->getJson($url.'?from=abc', $auth)->assertUnprocessable()->assertJsonPath('message', 'from must be a positive integer.');
        $this->getJson($url.'?to=0', $auth)->assertUnprocessable();
        $this->getJson($url.'?from=9', $auth)->assertNotFound()->assertJsonPath('message', 'Spec version not found.');
        $this->getJson($url.'?to=9', $auth)->assertNotFound();
        $this->getJson($url.'?from=2&to=2', $auth)->assertOk()->assertJsonPath('summary.has_changes', false);
    }

    public function test_projects_can_be_listed(): void
    {
        $project = $this->projectWithSpec();

        $this->getJson('/api/projects', ['Authorization' => 'Bearer '.$this->token()])
            ->assertOk()
            ->assertJsonPath('data.0.id', $project->public_id)
            ->assertJsonPath('data.0.latest_spec_version', 1);
    }

    public function test_operators_create_and_revoke_tokens_in_the_ui(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $component = Livewire::test(ApiTokens::class)->set('name', 'vigilo')->call('create');
        $plain = $component->get('plainToken');
        $this->assertIsString($plain);
        $this->assertSame([ApiTokens::ABILITY], $user->tokens()->sole()->abilities);

        $component->call('revoke', $user->tokens()->sole()->id);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_new_tokens_expire_and_expired_tokens_are_rejected(): void
    {
        $project = $this->projectWithSpec();
        $user = User::factory()->create();
        $this->actingAs($user);
        Livewire::test(ApiTokens::class)->set('name', 'vigilo')->call('create');
        $this->assertEqualsWithDelta(now()->addDays(180)->getTimestamp(), $user->tokens()->sole()->expires_at?->getTimestamp(), 5);
        auth()->logout();
        $this->app['auth']->forgetGuards();

        $expired = User::factory()->create()->createToken('old', [ApiTokens::ABILITY], now()->subMinute())->plainTextToken;
        $this->getJson("/api/projects/{$project->public_id}/spec", ['Authorization' => 'Bearer '.$expired])->assertUnauthorized();

        config(['felt.api_token_days' => 0]);
        $this->assertNull(ApiTokens::expiresAt());
    }

    public function test_responses_carry_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_token_command_prints_a_token(): void
    {
        User::factory()->create(['email' => 'ops@agency.test']);

        $this->assertSame(0, Artisan::call('felt:token', ['email' => 'ops@agency.test']));
        $this->assertSame(1, Artisan::call('felt:token', ['email' => 'nobody@agency.test']));
    }
}
