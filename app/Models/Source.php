<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SourceStatus;
use App\Enums\SourceType;
use App\Support\Redact;
use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A research source run for a project (one connector call, e.g. reviews of one competitor).
 *
 * @property int $id
 * @property int $project_id
 * @property SourceType $type
 * @property string|null $target
 * @property SourceStatus $status
 * @property int $progress
 * @property string|null $message
 * @property string|null $error
 * @property bool $uses_fake
 * @property int $signals_count
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property-read Project $project
 */
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    protected $fillable = [
        'type', 'target', 'status', 'progress', 'message', 'error',
        'uses_fake', 'signals_count', 'started_at', 'finished_at',
    ];

    protected $attributes = [
        'status' => 'pending',
        'progress' => 0,
    ];

    /**
     * @return array<string, string>
     */
    /**
     * Error texts can contain request URLs; credentials are stripped before they are stored or shown.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function error(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => $value === null ? null : Redact::secrets($value));
    }

    /**
     * Progress on a source keeps its project fresh, so the stuck-work reaper sees the run is alive.
     *
     * @var list<string>
     */
    protected $touches = ['project'];

    protected function casts(): array
    {
        return [
            'type' => SourceType::class,
            'status' => SourceStatus::class,
            'progress' => 'integer',
            'uses_fake' => 'boolean',
            'signals_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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
     * @return HasMany<Signal, $this>
     */
    public function signals(): HasMany
    {
        return $this->hasMany(Signal::class);
    }

    public function label(): string
    {
        return $this->target !== null && $this->target !== ''
            ? sprintf('%s: %s', $this->type->label(), $this->target)
            : $this->type->label();
    }

    public function markRunning(string $message, int $progress = 5): void
    {
        $this->update([
            'status' => SourceStatus::Running,
            'progress' => $progress,
            'message' => $message,
            'started_at' => $this->started_at ?? now(),
        ]);
    }

    public function reportProgress(int $progress, string $message): void
    {
        $this->update(['progress' => max(0, min(100, $progress)), 'message' => $message]);
    }

    public function markCompleted(int $signals, string $message): void
    {
        $this->update([
            'status' => SourceStatus::Completed,
            'progress' => 100,
            'signals_count' => $signals,
            'message' => $message,
            'finished_at' => now(),
        ]);
    }

    public function markFailed(string $error): void
    {
        $this->update([
            'status' => SourceStatus::Failed,
            'progress' => 100,
            'error' => mb_substr($error, 0, 2000),
            'message' => 'Failed',
            'finished_at' => now(),
        ]);
    }

    public function markSkipped(string $reason): void
    {
        $this->update([
            'status' => SourceStatus::Skipped,
            'progress' => 100,
            'message' => $reason,
            'finished_at' => now(),
        ]);
    }
}
