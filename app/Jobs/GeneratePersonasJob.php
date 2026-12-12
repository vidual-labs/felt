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

    public function __construct(public readonly int $projectId) {}

    public function handle(PersonaEngine $engine): void
    {
        $project = Project::query()->findOrFail($this->projectId);
        $project->update(['status' => ProjectStatus::GeneratingPersonas, 'last_error' => null]);

        try {
            $engine->generate($project);
            $project->update(['status' => ProjectStatus::PersonasReady]);
        } catch (Throwable $e) {
            report($e);
            $project->update(['status' => ProjectStatus::Failed, 'last_error' => 'Persona generation failed: '.$e->getMessage()]);
            // Stop a running chain without rethrowing into a synchronous request.
            $this->fail($e);
        }
    }
}
