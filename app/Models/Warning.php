<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Platform;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use Database\Factories\WarningFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $targeting_spec_id
 * @property int|null $persona_id
 * @property WarningCode $code
 * @property WarningSeverity $severity
 * @property Platform|null $platform
 * @property string $message
 * @property array<string, mixed>|null $context
 * @property-read Persona|null $persona
 */
class Warning extends Model
{
    /** @use HasFactory<WarningFactory> */
    use HasFactory;

    protected $fillable = ['project_id', 'targeting_spec_id', 'persona_id', 'code', 'severity', 'platform', 'message', 'context'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code' => WarningCode::class,
            'severity' => WarningSeverity::class,
            'platform' => Platform::class,
            'context' => 'array',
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
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * @return BelongsTo<TargetingSpec, $this>
     */
    public function targetingSpec(): BelongsTo
    {
        return $this->belongsTo(TargetingSpec::class);
    }
}
