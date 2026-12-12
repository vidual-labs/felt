<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EvidenceLevel;
use App\Enums\PersonaType;
use Database\Factories\PersonaFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property PersonaType $type
 * @property string $name
 * @property string $headline
 * @property string $summary
 * @property int $position
 * @property int|null $customer_segment index of the customer segment this persona was created from
 * @property string|null $generated_by
 * @property-read Project $project
 * @property-read Collection<int, PersonaAttribute> $personaAttributes
 */
class Persona extends Model
{
    /** @use HasFactory<PersonaFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = ['type', 'name', 'headline', 'summary', 'position', 'customer_segment', 'generated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PersonaType::class,
            'position' => 'integer',
            'customer_segment' => 'integer',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Named personaAttributes to avoid clashing with Eloquent's $attributes property.
     *
     * @return HasMany<PersonaAttribute, $this>
     */
    public function personaAttributes(): HasMany
    {
        return $this->hasMany(PersonaAttribute::class)->orderBy('id');
    }

    public function isNegative(): bool
    {
        return $this->type->isNegative();
    }

    /**
     * @return array{sourced: int, plausible: int, hypothesis: int}
     */
    public function evidenceCounts(): array
    {
        $counts = ['sourced' => 0, 'plausible' => 0, 'hypothesis' => 0];
        foreach ($this->personaAttributes as $attribute) {
            $counts[$attribute->evidence_level->value]++;
        }

        return $counts;
    }

    /**
     * @return Collection<int, PersonaAttribute>
     */
    public function attributesInCategory(string $category): Collection
    {
        return $this->personaAttributes->where('category', $category)->values();
    }

    public function isHypothesisHeavy(): bool
    {
        $counts = $this->evidenceCounts();
        $total = array_sum($counts);

        return $total > 0 && $counts[EvidenceLevel::Hypothesis->value] / $total > 0.5;
    }
}
