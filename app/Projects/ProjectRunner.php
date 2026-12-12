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

        GeneratePersonasJob::dispatch($project->id, $this->claim($project, ProjectStatus::GeneratingPersonas));
    }

    /** Personas followed by a fresh targeting spec. */
    public function generatePersonasAndSpec(Project $project): void
    {
        $this->assertIdle($project);
        if (! $this->canGeneratePersonas($project)) {
            throw ProjectActionNotAllowed::because('Run the research first: personas are built from its signals.');
        }

        $runId = $this->claim($project, ProjectStatus::GeneratingPersonas);
        Bus::chain([
            new GeneratePersonasJob($project->id, $runId, thenBuildSpec: true),
            new BuildTargetingSpecJob($project->id, $runId),
        ])->dispatch();
    }

    public function buildSpec(Project $project): void
    {
        $this->assertIdle($project);
        if (! $this->canBuildSpec($project)) {
            throw ProjectActionNotAllowed::because('Generate personas first: the targeting spec is built per persona.');
        }

        BuildTargetingSpecJob::dispatch($project->id, $this->claim($project, ProjectStatus::BuildingSpec));
    }

    public function canGeneratePersonas(Project $project): bool
    {
        return ! $project->status->isBusy() && $project->signals()->exists();
    }

    public function canBuildSpec(Project $project): bool
    {
        return ! $project->status->isBusy() && $project->personas()->exists();
    }

    /** Atomic start of a step; loses cleanly against a concurrent click. */
    private function claim(Project $project, ProjectStatus $status): string
    {
        return $project->claimRun($status, ['auto_continue' => false])
            ?? throw ProjectActionNotAllowed::because('This project is already running. Wait until the current step has finished.');
    }

    private function assertIdle(Project $project): void
    {
        if ($project->status->isBusy()) {
            throw ProjectActionNotAllowed::because('This project is already running. Wait until the current step has finished.');
        }
    }
}
