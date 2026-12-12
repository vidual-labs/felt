<?php

declare(strict_types=1);

namespace App\Personas;

use App\Models\Persona;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

final class PersonaEngine
{
    public function __construct(
        private readonly PersonaGenerator $generator,
        private readonly PersonaRefiner $refiner,
    ) {}

    /**
     * @return list<Persona>
     */
    public function generate(Project $project): array
    {
        // One transaction: a failing refinement must not leave unrefined personas behind.
        return DB::transaction(function () use ($project): array {
            $personas = $this->generator->generate($project);
            $this->refiner->refine($project);

            return $personas;
        });
    }
}
