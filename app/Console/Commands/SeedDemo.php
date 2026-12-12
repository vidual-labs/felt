<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Connectors\Contracts\AdLibrary;
use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Contracts\ReviewsProvider;
use App\Connectors\Contracts\WebsiteCrawler;
use App\Llm\LlmRouter;
use App\Llm\StructuredOutput;
use App\Models\Project;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/**
 * Creates the demo clients and runs the full pipeline on fakes, synchronously.
 * Never calls a live API, whatever keys are configured.
 */
final class SeedDemo extends Command
{
    protected $signature = 'felt:demo';

    protected $description = 'Create three demo client projects and run them end to end on fake connectors';

    public function handle(): int
    {
        config([
            'felt.fake_connectors' => true,
            'felt.llm.fake' => true,
            'queue.default' => 'sync',
        ]);
        foreach ([WebsiteCrawler::class, ReviewsProvider::class, AdLibrary::class, MetaTargeting::class, KeywordPlanner::class, LlmRouter::class, StructuredOutput::class] as $abstract) {
            $this->laravel->forgetInstance($abstract);
        }

        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        $rows = Project::query()
            ->whereIn('client_name', array_column(DemoSeeder::PROJECTS, 'client_name'))
            ->withCount(['signals', 'personas', 'targetingSpecs', 'warnings'])
            ->get()
            ->map(static fn (Project $p): array => [$p->client_name, $p->status->label(), $p->signals_count, $p->personas_count, $p->targeting_specs_count, $p->warnings_count]);

        $this->table(['Client', 'Status', 'Signals', 'Personas', 'Spec versions', 'Warnings'], $rows->all());

        return self::SUCCESS;
    }
}
