<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Personas\PersonaEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class GeneratePersonasJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    /**
     * @param  bool  $thenBuildSpec  a BuildTargetingSpecJob follows in the same chain
     */
    public function __construct(
        public readonly int $projectId,
        public readonly string $runId,
        public readonly bool $thenBuildSpec = false,
    ) {}

    public function handle(PersonaEngine $engine): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || ! $project->isCurrentRun($this->runId, ProjectStatus::GeneratingPersonas)) {
            return;
        }

        try {
            $engine->generate($project);
            $project->update(['status' => $this->thenBuildSpec ? ProjectStatus::BuildingSpec : ProjectStatus::PersonasReady]);
        } catch (Throwable $e) {
            report($e);
            $project->update(['status' => ProjectStatus::Failed, 'last_error' => 'Persona generation failed: '.$e->getMessage()]);
            // Stop a running chain without rethrowing into a synchronous request.
            $this->fail($e);
        }
    }

    /** Also called when the worker times out or dies: never leave the project busy. */
    public function failed(?Throwable $e): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project !== null && $project->isCurrentRun($this->runId, ProjectStatus::GeneratingPersonas)) {
            $project->update(['status' => ProjectStatus::Failed, 'last_error' => 'Persona generation stopped: '.($e?->getMessage() ?? 'the worker stopped.')]);
        }
    }
}
