<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DataClassification;
use App\Enums\SignalKind;
use App\Models\Project;
use App\Models\Signal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Signal>
 */
class SignalFactory extends Factory
{
    protected $model = Signal::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'source_id' => null,
            'kind' => SignalKind::Motivation,
            'title' => $this->faker->sentence(5),
            'content' => $this->faker->paragraph(),
            'source_url' => 'https://example.com/'.$this->faker->slug(),
            'retrieved_at' => now(),
            'classification' => DataClassification::Public,
            'weight' => 0.6,
        ];
    }
}
