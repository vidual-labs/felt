<?php

declare(strict_types=1);

namespace App\Research;

use App\Enums\DataClassification;
use App\Enums\SignalKind;
use App\Models\Signal;
use App\Models\Source;
use Illuminate\Support\Str;

/**
 * Stores signals with provenance (source URL and retrieval timestamp).
 */
final class SignalWriter
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    public function write(
        Source $source,
        SignalKind $kind,
        string $title,
        string $content,
        string $sourceUrl,
        float $weight = 0.5,
        ?array $data = null,
        DataClassification $classification = DataClassification::Public,
    ): Signal {
        $signal = new Signal([
            'kind' => $kind,
            'title' => Str::limit(trim($title), 250, ''),
            'content' => trim($content),
            'source_url' => $sourceUrl,
            'retrieved_at' => now(),
            'weight' => max(0.0, min(1.0, round($weight, 2))),
            'data' => $data,
            'classification' => $classification,
        ]);
        $signal->project()->associate($source->project_id);
        $signal->source()->associate($source);
        $signal->save();

        return $signal;
    }
}
