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
 *
 * A project counts as stuck when nothing has touched it for the cutoff period: source progress touches
 * the project, so research that is still moving is left alone. Reaping clears the run id, so jobs of
 * the reaped run that still arrive later do nothing.
 */
final class ReapStuckWork extends Command
{
    protected $signature = 'felt:reap-stuck {--minutes=45 : Minutes without any progress after which work counts as stuck}';

    protected $description = 'Fail project steps and research sources that have stopped making progress';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(max(5, (int) $this->option('minutes')));
        $unfinished = [SourceStatus::Pending, SourceStatus::Running];

        $projects = Project::query()
            ->whereIn('status', array_filter(ProjectStatus::cases(), static fn (ProjectStatus $s): bool => $s->isBusy()))
            ->where('updated_at', '<', $cutoff)
            ->get();

        $sourceCount = 0;
        foreach ($projects as $project) {
            foreach ($project->sources()->whereIn('status', $unfinished)->get() as $source) {
                $source->markFailed('Timed out: the worker stopped before this source finished.');
                $sourceCount++;
            }
            $project->forceFill([
                'status' => ProjectStatus::Failed,
                'run_id' => null,
                'last_error' => 'The background step stopped making progress. Check that the queue worker is running, then try again.',
            ])->save();
        }

        // Sources left unfinished under a project that is no longer busy (e.g. after a crash mid-batch).
        $orphans = Source::query()
            ->whereIn('status', $unfinished)
            ->where('updated_at', '<', $cutoff)
            ->whereHas('project', static fn ($q) => $q->whereNotIn('status', array_filter(ProjectStatus::cases(), static fn (ProjectStatus $s): bool => $s->isBusy())))
            ->get();
        foreach ($orphans as $source) {
            $source->markFailed('Timed out: the worker stopped before this source finished.');
            $sourceCount++;
        }

        $this->info(sprintf('Reaped %d projects and %d sources.', $projects->count(), $sourceCount));

        return self::SUCCESS;
    }
}
