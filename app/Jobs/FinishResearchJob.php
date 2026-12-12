<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ProjectStatus;
use App\Enums\SourceStatus;
use App\Models\Project;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;

final class FinishResearchJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $projectId) {}

    public function handle(): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || $project->status !== ProjectStatus::Researching) {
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

        $project->update(['status' => ProjectStatus::Researched]);

        if ($project->auto_continue) {
            Bus::chain([
                new GeneratePersonasJob($project->id),
                new BuildTargetingSpecJob($project->id),
            ])->dispatch();
        }
    }
}
