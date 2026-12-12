<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Project;
use App\Models\Warning;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warning>
 */
class WarningFactory extends Factory
{
    protected $model = Warning::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'code' => WarningCode::PersonaOverlap,
            'severity' => WarningSeverity::Warning,
            'platform' => null,
            'message' => 'Two personas overlap.',
        ];
    }
}
