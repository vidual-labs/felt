<?php

declare(strict_types=1);

namespace App\Models;

use App\Customers\CustomerSegmenter;
use App\Customers\SegmentModel;
use App\Enums\CustomerImportStatus;
use App\Support\Redact;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Customer data of one project. Only aggregates and segments are kept, encrypted; the uploaded file is
 * stored encrypted under raw_path until it has been aggregated and is then deleted.
 *
 * @phpstan-import-type Segment from CustomerSegmenter
 *
 * @property int $id
 * @property int $project_id
 * @property CustomerImportStatus $status
 * @property string $filename
 * @property string|null $raw_path
 * @property list<array{index: int, header: string, suggested: string, locked: string|null, filled: float, examples: list<string>}>|null $columns
 * @property array<int|string, string>|null $mapping column index => field value
 * @property int|null $row_count
 * @property array{rows: int, fields: list<array<string, mixed>>, highlights: list<string>}|null $aggregates
 * @property list<Segment>|null $segments
 * @property array<string, mixed>|null $segment_model see {@see SegmentModel}
 * @property string|null $error
 * @property Carbon|null $processed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Project $project
 */
class CustomerImport extends Model
{
    public const DISK = 'local';

    protected $fillable = [
        'status', 'filename', 'raw_path', 'columns', 'mapping', 'row_count', 'aggregates', 'segments', 'segment_model', 'error', 'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CustomerImportStatus::class,
            'columns' => 'encrypted:array',
            'mapping' => 'array',
            'row_count' => 'integer',
            'aggregates' => 'encrypted:array',
            'segments' => 'encrypted:array',
            'segment_model' => 'encrypted:array',
            'processed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Never leave a raw file behind, however the import ends.
        static::deleting(static function (CustomerImport $import): void {
            $import->deleteRawFile();
        });
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function deleteRawFile(): void
    {
        if ($this->raw_path !== null) {
            Storage::disk(self::DISK)->delete($this->raw_path);
            if ($this->exists) {
                $this->forceFill(['raw_path' => null])->saveQuietly();
            }
        }
    }

    public function isReady(): bool
    {
        return $this->status === CustomerImportStatus::Ready && $this->aggregates !== null;
    }

    /** @return list<Segment> */
    public function segmentList(): array
    {
        return array_values($this->segments ?? []);
    }

    /** The model that places customers in the stored segments; null for imports made before it existed. */
    public function assignmentModel(): ?SegmentModel
    {
        return $this->segmentList() === [] ? null : SegmentModel::fromArray($this->segment_model);
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function error(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => $value === null ? null : Redact::secrets($value));
    }
}
