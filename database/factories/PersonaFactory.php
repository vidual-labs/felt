<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PersonaType;
use App\Models\Persona;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Persona>
 */
class PersonaFactory extends Factory
{
    protected $model = Persona::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'type' => PersonaType::Buyer,
            'name' => 'Discerning Regular '.$this->faker->firstName(),
            'headline' => 'Buyer, 25–44, Munich',
            'summary' => $this->faker->paragraph(),
            'position' => 0,
            'generated_by' => 'fake-cloud',
        ];
    }
}
