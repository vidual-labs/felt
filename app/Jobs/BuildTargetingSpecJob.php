<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Targeting\TargetingSpecBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class BuildTargetingSpecJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public readonly int $projectId, public readonly string $runId) {}

    public function handle(TargetingSpecBuilder $builder): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || ! $project->isCurrentRun($this->runId, ProjectStatus::BuildingSpec)) {
            return;
        }
        if ($project->personas()->count() === 0) {
            $project->update(['status' => ProjectStatus::Failed, 'last_error' => 'No personas to build a targeting spec from.']);

            return;
        }

        try {
            $builder->build($project);
            $project->update(['status' => ProjectStatus::Ready]);
        } catch (Throwable $e) {
            report($e);
            $project->update(['status' => ProjectStatus::Failed, 'last_error' => 'Targeting spec failed: '.$e->getMessage()]);
            $this->fail($e);
        }
    }

    /** Also called when the worker times out or dies: never leave the project busy. */
    public function failed(?Throwable $e): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project !== null && $project->isCurrentRun($this->runId, ProjectStatus::BuildingSpec)) {
            $project->update(['status' => ProjectStatus::Failed, 'last_error' => 'Targeting spec stopped: '.($e?->getMessage() ?? 'the worker stopped.')]);
        }
    }
}
