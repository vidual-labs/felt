<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\SourceStatus;
use App\Jobs\BuildTargetingSpecJob;
use App\Jobs\FinishResearchJob;
use App\Jobs\GeneratePersonasJob;
use App\Models\Project;
use App\Models\Signal;
use App\Models\Source;
use App\Projects\ProjectActionNotAllowed;
use App\Projects\ProjectRunner;
use App\Research\ResearchPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

final class PipelineRobustnessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_one_step_can_be_claimed_at_a_time(): void
    {
        $project = Project::factory()->create();
        $sameRowElsewhere = Project::query()->findOrFail($project->id); // e.g. a second browser tab

        $this->assertNotNull($project->claimRun(ProjectStatus::Researching));
        $this->assertNull($sameRowElsewhere->claimRun(ProjectStatus::BuildingSpec), 'a stale in-memory status must not allow a second run');
    }

    public function test_a_finish_job_from_an_older_run_does_nothing(): void
    {
        Bus::fake();
        $project = Project::factory()->create();
        $oldRun = (string) $project->claimRun(ProjectStatus::Researching);
        $project->update(['status' => ProjectStatus::Failed]);

        app(ResearchPipeline::class)->start($project->refresh()); // new run, sources still pending
        (new FinishResearchJob($project->id, $oldRun))->handle();

        $project->refresh();
        $this->assertSame(ProjectStatus::Researching, $project->status);
        $this->assertNotSame($oldRun, $project->run_id);
    }

    public function test_auto_continue_stays_busy_between_steps(): void
    {
        Bus::fake();
        $project = Project::factory()->create();
        $runId = (string) $project->claimRun(ProjectStatus::Researching, ['auto_continue' => true]);
        Source::factory()->for($project)->create(['status' => SourceStatus::Completed]);
        Signal::factory()->for($project)->create();

        (new FinishResearchJob($project->id, $runId))->handle();

        $this->assertSame(ProjectStatus::GeneratingPersonas, $project->refresh()->status);
        $this->assertTrue($project->status->isBusy(), 'the UI keeps polling');
        Bus::assertChained([GeneratePersonasJob::class, BuildTargetingSpecJob::class]);
    }

    public function test_job_failure_handlers_release_the_project(): void
    {
        $project = Project::factory()->create();
        $runId = (string) $project->claimRun(ProjectStatus::BuildingSpec);

        (new BuildTargetingSpecJob($project->id, $runId))->failed(new \RuntimeException('Job timed out.'));

        $project->refresh();
        $this->assertSame(ProjectStatus::Failed, $project->status);
        $this->assertStringContainsString('timed out', (string) $project->last_error);
    }

    public function test_the_reaper_leaves_progressing_research_alone_and_fails_stalled_runs(): void
    {
        $this->travelTo(now()->subHour());
        $active = Project::factory()->create();
        $active->claimRun(ProjectStatus::Researching);
        $activeSource = Source::factory()->for($active)->create(['status' => SourceStatus::Running]);
        $stalled = Project::factory()->create();
        $stalled->claimRun(ProjectStatus::Researching);
        $stalledSource = Source::factory()->for($stalled)->create(['status' => SourceStatus::Pending]);
        $this->travelBack();

        $activeSource->reportProgress(50, 'Still working'); // touches the project

        $this->assertSame(0, Artisan::call('felt:reap-stuck'));

        $this->assertSame(ProjectStatus::Researching, $active->refresh()->status);
        $this->assertSame(SourceStatus::Running, $activeSource->refresh()->status);
        $this->assertSame(ProjectStatus::Failed, $stalled->refresh()->status);
        $this->assertNull($stalled->run_id);
        $this->assertSame(SourceStatus::Failed, $stalledSource->refresh()->status);
    }

    public function test_runner_actions_refuse_to_start_while_busy(): void
    {
        $project = Project::factory()->create();
        $project->claimRun(ProjectStatus::Researching);

        $this->expectException(ProjectActionNotAllowed::class);
        app(ProjectRunner::class)->runAll($project);
    }
}
