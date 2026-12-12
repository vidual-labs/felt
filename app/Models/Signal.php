<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DataClassification;
use App\Enums\SignalKind;
use Database\Factories\SignalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A single research finding with its provenance.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $source_id
 * @property SignalKind $kind
 * @property string $title
 * @property string $content
 * @property array<string, mixed>|null $data
 * @property string $source_url
 * @property Carbon $retrieved_at
 * @property DataClassification $classification
 * @property float $weight
 * @property-read Project $project
 * @property-read Source|null $source
 */
class Signal extends Model
{
    /** @use HasFactory<SignalFactory> */
    use HasFactory;

    protected $fillable = [
        'source_id', 'kind', 'title', 'content', 'data', 'source_url',
        'retrieved_at', 'classification', 'weight',
    ];

    protected $attributes = [
        'classification' => 'public',
        'weight' => 0.5,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SignalKind::class,
            'data' => 'array',
            'retrieved_at' => 'datetime',
            'classification' => DataClassification::class,
            'weight' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /**
     * @return BelongsToMany<PersonaAttribute, $this>
     */
    public function personaAttributes(): BelongsToMany
    {
        return $this->belongsToMany(PersonaAttribute::class);
    }

    public function sourceHost(): string
    {
        $host = parse_url($this->source_url, PHP_URL_HOST);

        return is_string($host) ? preg_replace('/^www\./', '', $host) ?? $host : $this->source_url;
    }
}
