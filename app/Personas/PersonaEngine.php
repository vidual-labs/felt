<?php

declare(strict_types=1);

namespace App\Personas;

use App\Models\Persona;
use App\Models\Project;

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
        $personas = $this->generator->generate($project);
        $this->refiner->refine($project);

        return $personas;
    }
}
