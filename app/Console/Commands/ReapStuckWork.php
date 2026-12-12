<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ProjectStatus;
use App\Enums\SourceStatus;
use App\Models\Project;
use App\Models\Source;
use Illuminate\Console\Command;

/**
 * Marks work as failed when a worker died mid-job, so the UI never shows "running" forever.
 */
final class ReapStuckWork extends Command
{
    protected $signature = 'felt:reap-stuck {--minutes=45 : Age after which running work counts as stuck}';

    protected $description = 'Fail research sources and project steps that have been running for too long';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(max(5, (int) $this->option('minutes')));

        $sources = Source::query()
            ->whereIn('status', [SourceStatus::Pending, SourceStatus::Running])
            ->where('updated_at', '<', $cutoff)
            ->get();
        foreach ($sources as $source) {
            $source->markFailed('Timed out: the worker stopped before this source finished.');
        }

        $projects = Project::query()
            ->whereIn('status', array_filter(ProjectStatus::cases(), static fn (ProjectStatus $s): bool => $s->isBusy()))
            ->where('updated_at', '<', $cutoff)
            ->get();
        foreach ($projects as $project) {
            $project->update([
                'status' => ProjectStatus::Failed,
                'last_error' => 'The background step timed out. Check that the queue worker is running, then try again.',
            ]);
        }

        $this->info(sprintf('Reaped %d sources and %d projects.', $sources->count(), $projects->count()));

        return self::SUCCESS;
    }
}
