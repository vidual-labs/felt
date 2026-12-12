<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ProjectStatus;
use App\Enums\SourceStatus;
use App\Models\Project;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;

/**
 * Runs once all sources of a research batch are done. Only acts on the run that started the batch.
 */
final class FinishResearchJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $projectId, public readonly string $runId) {}

    public function handle(): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || ! $project->isCurrentRun($this->runId, ProjectStatus::Researching)) {
            return;
        }

        $completed = $project->sources()->where('status', SourceStatus::Completed)->count();
        if ($completed === 0 || $project->signals()->count() === 0) {
            $project->update([
                'status' => ProjectStatus::Failed,
                'last_error' => 'Research produced no signals. Check the failed sources.',
            ]);

            return;
        }

        if (! $project->auto_continue) {
            $project->update(['status' => ProjectStatus::Researched]);

            return;
        }

        // Stay busy between steps so the UI keeps polling and no other action can start in the gap.
        $project->update(['status' => ProjectStatus::GeneratingPersonas]);
        Bus::chain([
            new GeneratePersonasJob($project->id, $this->runId, thenBuildSpec: true),
            new BuildTargetingSpecJob($project->id, $this->runId),
        ])->dispatch();
    }
}
