<?php

declare(strict_types=1);

namespace App\Research\Handlers;

use App\Enums\DataClassification;
use App\Enums\SignalKind;
use App\Llm\LlmRouter;
use App\Llm\StructuredOutput;
use App\Models\Source;
use App\Research\SignalWriter;
use App\Research\SourceHandler;
use App\Support\Competitor;
use App\Support\Region;
use App\Targeting\Locale;

/**
 * Web research with the cloud model and web search. Only public project fields are sent;
 * confidential notes never appear in this prompt.
 */
final class WebResearchHandler implements SourceHandler
{
    public function __construct(
        private readonly StructuredOutput $llm,
        private readonly LlmRouter $router,
        private readonly SignalWriter $signals,
    ) {}

    public function usesFake(): bool
    {
        return $this->router->cloud()?->isFake() !== false;
    }

    public function handle(Source $source): int
    {
        $project = $source->project;
        $source->reportProgress(20, 'Researching the market on the web');

        $result = $this->llm->generate('web_research', [
            'client_name' => $project->client_name,
            'website' => $project->website ?? 'n/a',
            'offer_description' => $project->offer_description,
            'regions' => implode('; ', array_map(static fn (Region $r): string => $r->describe(), $project->regionList())),
            'language' => Locale::languageName($project->language),
            'dimensions' => $project->dimensions(),
            'competitors' => array_map(static fn (Competitor $c): array => $c->toArray(), $project->competitorList()),
        ], DataClassification::Public, webSearch: true, schema: 'signals');

        $source->reportProgress(80, 'Storing findings');

        // Only keep findings whose URL the model actually retrieved (when citations are reported).
        $cited = array_map(static fn (array $c): string => $c['url'], $result->response->citations);
        $count = 0;
        foreach ((array) $result->data['signals'] as $signal) {
            if ($cited !== [] && ! in_array($signal['source_url'], $cited, true)) {
                continue;
            }
            $this->signals->write($source, SignalKind::from($signal['kind']), $signal['title'], $signal['content'], $signal['source_url'], (float) $signal['weight']);
            $count++;
        }

        return $count;
    }
}
