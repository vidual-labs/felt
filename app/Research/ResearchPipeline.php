<?php

declare(strict_types=1);

namespace App\Research;

use App\Enums\ProjectStatus;
use App\Jobs\FinishResearchJob;
use App\Jobs\RunSourceJob;
use App\Models\Project;
use App\Models\Source;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

/**
 * Starts (or restarts) outside-in research for a project.
 */
final class ResearchPipeline
{
    public function __construct(
        private readonly ResearchPlanner $planner,
        private readonly SourceHandlerRegistry $handlers,
    ) {}

    /**
     * @param  bool  $continue  generate personas and the targeting spec automatically afterwards
     */
    public function start(Project $project, bool $continue = false): void
    {
        $sources = DB::transaction(function () use ($project, $continue): array {
            // Research replaces previous findings; personas depend on them and are reset as well.
            // Published targeting specs are immutable and stay as version history.
            $project->personas()->delete();
            $project->signals()->delete();
            $project->sources()->delete();

            $project->update([
                'status' => ProjectStatus::Researching,
                'auto_continue' => $continue,
                'last_error' => null,
            ]);

            $sources = [];
            foreach ($this->planner->plan($project) as $item) {
                $source = new Source([
                    'type' => $item['type'],
                    'target' => $item['target'],
                    'message' => 'Queued',
                    'uses_fake' => $this->handlers->for($item['type'])->usesFake(),
                ]);
                $project->sources()->save($source);
                $sources[] = $source;
            }

            return $sources;
        });

        $projectId = $project->id;

        Bus::batch(array_map(static fn (Source $s): RunSourceJob => new RunSourceJob($s->id), $sources))
            ->name('research:'.$project->public_id)
            ->allowFailures()
            ->finally(static function (Batch $batch) use ($projectId): void {
                FinishResearchJob::dispatch($projectId);
            })
            ->dispatch();
    }
}
