<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SourceStatus;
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

    /** Also called when the worker times out or dies: the batch then still finishes. */
    public function failed(?Throwable $e): void
    {
        $source = Source::query()->find($this->sourceId);
        if ($source !== null && in_array($source->status, [SourceStatus::Pending, SourceStatus::Running], true)) {
            $source->markFailed('Stopped: '.($e?->getMessage() ?? 'the worker stopped.'));
        }
    }

    public function handle(SourceHandlerRegistry $registry): void
    {
        if ($this->batch()?->cancelled() === true) {
            return;
        }

        $source = Source::query()->with('project')->find($this->sourceId);
        // Gone (research restarted) or already finished (e.g. failed by the stuck-work reaper).
        if ($source === null || $source->status !== SourceStatus::Pending) {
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
