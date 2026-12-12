<?php

declare(strict_types=1);

namespace App\Models;

use App\Targeting\SpecSchemaValidator;
use Database\Factories\TargetingSpecFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A versioned, schema-validated targeting spec. Specs are immutable: a rebuild creates a new version.
 *
 * @property int $id
 * @property int $project_id
 * @property int $version
 * @property string $schema_version
 * @property array<string, mixed> $spec
 * @property Carbon $created_at
 * @property-read Project $project
 */
class TargetingSpec extends Model
{
    /** @use HasFactory<TargetingSpecFactory> */
    use HasFactory;

    protected $fillable = ['version', 'schema_version', 'spec'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'spec' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // The JSON column is validated against the versioned schema before every write.
        static::saving(static function (TargetingSpec $spec): void {
            if ($spec->exists && $spec->isDirty('spec')) {
                throw new LogicException('Targeting specs are immutable. Build a new version instead.');
            }
            app(SpecSchemaValidator::class)->assertValid($spec->spec);
        });
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<Warning, $this>
     */
    public function warnings(): HasMany
    {
        return $this->hasMany(Warning::class);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function personas(): array
    {
        /** @var list<array<string, mixed>> $personas */
        $personas = $this->spec['personas'] ?? [];

        return $personas;
    }

    public function specJson(bool $pretty = true): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

        return json_encode($this->spec, $pretty ? $flags | JSON_PRETTY_PRINT : $flags);
    }
}
