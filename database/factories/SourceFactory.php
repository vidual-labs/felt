<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SourceStatus;
use App\Enums\SourceType;
use App\Models\Project;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    protected $model = Source::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'type' => SourceType::WebResearch,
            'target' => null,
            'status' => SourceStatus::Completed,
            'progress' => 100,
            'message' => 'Done',
            'uses_fake' => true,
        ];
    }
}
