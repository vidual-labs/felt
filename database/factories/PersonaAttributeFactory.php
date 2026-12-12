<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DataClassification;
use App\Enums\EvidenceLevel;
use App\Models\Persona;
use App\Models\PersonaAttribute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PersonaAttribute>
 */
class PersonaAttributeFactory extends Factory
{
    protected $model = PersonaAttribute::class;

    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'category' => 'goals',
            'label' => 'Goal',
            'value' => $this->faker->sentence(),
            'evidence_level' => EvidenceLevel::Hypothesis,
            'rationale' => null,
            'classification' => DataClassification::Public,
        ];
    }
}
