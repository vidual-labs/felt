<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DataClassification;
use App\Enums\EvidenceLevel;
use Database\Factories\PersonaAttributeFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One attribute of a persona with its evidence level and the signals that support it.
 *
 * @property int $id
 * @property int $persona_id
 * @property string $category
 * @property string $label
 * @property string $value
 * @property EvidenceLevel $evidence_level
 * @property string|null $rationale
 * @property DataClassification $classification
 * @property-read Persona $persona
 * @property-read Collection<int, Signal> $signals
 */
class PersonaAttribute extends Model
{
    /** @use HasFactory<PersonaAttributeFactory> */
    use HasFactory;

    public const CATEGORIES = [
        'demographics' => 'Demographics',
        'location' => 'Location',
        'job' => 'Job and context',
        'goals' => 'Goals and motivations',
        'pain_points' => 'Pain points',
        'objections' => 'Objections',
        'triggers' => 'Buying triggers',
        'interests' => 'Interests',
        'channels' => 'Channels and media',
        'search_behavior' => 'Search behavior',
        'exclusion' => 'Exclusion criteria',
    ];

    protected $fillable = ['category', 'label', 'value', 'evidence_level', 'rationale', 'classification'];

    protected $attributes = [
        'classification' => 'public',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'evidence_level' => EvidenceLevel::class,
            'classification' => DataClassification::class,
        ];
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * @return BelongsToMany<Signal, $this>
     */
    public function signals(): BelongsToMany
    {
        return $this->belongsToMany(Signal::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', $this->category));
    }
}
