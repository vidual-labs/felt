<?php

declare(strict_types=1);

namespace App\Projects;

use App\Enums\ProjectStatus;
use App\Jobs\BuildTargetingSpecJob;
use App\Jobs\GeneratePersonasJob;
use App\Models\Project;
use App\Research\ResearchPipeline;
use Illuminate\Support\Facades\Bus;

/**
 * Entry point for operator actions on a project. Every step is queued; the UI polls the status.
 */
final class ProjectRunner
{
    public function __construct(private readonly ResearchPipeline $research) {}

    /** Research, personas and targeting spec in one go. */
    public function runAll(Project $project): void
    {
        $this->assertIdle($project);
        $this->research->start($project, continue: true);
    }

    public function research(Project $project): void
    {
        $this->assertIdle($project);
        $this->research->start($project, continue: false);
    }

    public function generatePersonas(Project $project): void
    {
        $this->assertIdle($project);
        if (! $this->canGeneratePersonas($project)) {
            throw ProjectActionNotAllowed::because('Run the research first: personas are built from its signals.');
        }

        $project->update(['status' => ProjectStatus::GeneratingPersonas, 'auto_continue' => false, 'last_error' => null]);
        GeneratePersonasJob::dispatch($project->id);
    }

    /** Personas followed by a fresh targeting spec. */
    public function generatePersonasAndSpec(Project $project): void
    {
        $this->assertIdle($project);
        if (! $this->canGeneratePersonas($project)) {
            throw ProjectActionNotAllowed::because('Run the research first: personas are built from its signals.');
        }

        $project->update(['status' => ProjectStatus::GeneratingPersonas, 'last_error' => null]);
        Bus::chain([new GeneratePersonasJob($project->id), new BuildTargetingSpecJob($project->id)])->dispatch();
    }

    public function buildSpec(Project $project): void
    {
        $this->assertIdle($project);
        if (! $this->canBuildSpec($project)) {
            throw ProjectActionNotAllowed::because('Generate personas first: the targeting spec is built per persona.');
        }

        $project->update(['status' => ProjectStatus::BuildingSpec, 'last_error' => null]);
        BuildTargetingSpecJob::dispatch($project->id);
    }

    public function canGeneratePersonas(Project $project): bool
    {
        return ! $project->status->isBusy() && $project->signals()->exists();
    }

    public function canBuildSpec(Project $project): bool
    {
        return ! $project->status->isBusy() && $project->personas()->exists();
    }

    private function assertIdle(Project $project): void
    {
        if ($project->status->isBusy()) {
            throw ProjectActionNotAllowed::because('This project is already running. Wait until the current step has finished.');
        }
    }
}
