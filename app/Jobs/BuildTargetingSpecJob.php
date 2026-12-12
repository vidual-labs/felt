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

    public function __construct(public readonly int $projectId) {}

    public function handle(TargetingSpecBuilder $builder): void
    {
        $project = Project::query()->findOrFail($this->projectId);
        if ($project->personas()->count() === 0) {
            return;
        }

        $project->update(['status' => ProjectStatus::BuildingSpec, 'last_error' => null]);

        try {
            $builder->build($project);
            $project->update(['status' => ProjectStatus::Ready]);
        } catch (Throwable $e) {
            report($e);
            $project->update(['status' => ProjectStatus::Failed, 'last_error' => 'Targeting spec failed: '.$e->getMessage()]);
            $this->fail($e);
        }
    }
}
