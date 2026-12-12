<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Source;
use App\Research\SourceHandlerRegistry;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs one research source. A failing source is recorded on the Source and does not fail the batch.
 */
final class RunSourceJob implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public readonly int $sourceId) {}

    public function handle(SourceHandlerRegistry $registry): void
    {
        if ($this->batch()?->cancelled() === true) {
            return;
        }

        $source = Source::query()->with('project')->find($this->sourceId);
        if ($source === null) {
            return;
        }

        $source->markRunning('Starting');

        try {
            $handler = $registry->for($source->type);
            $count = $handler->handle($source);
            $source->markCompleted($count, $count === 1 ? '1 signal' : "{$count} signals");
        } catch (Throwable $e) {
            report($e);
            $source->markFailed($e->getMessage());
        }
    }
}
