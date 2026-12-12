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

        // Only keep findings whose URL the search actually returned. A finding without a retrieved
        // source (or any finding when the search returned nothing) could be invented, so it is dropped.
        $retrieved = [];
        foreach ($result->response->citations as $citation) {
            $retrieved[self::normalizeUrl($citation['url'])] = true;
        }
        $count = 0;
        foreach ((array) $result->data['signals'] as $signal) {
            if (! isset($retrieved[self::normalizeUrl((string) $signal['source_url'])])) {
                continue;
            }
            $this->signals->write($source, SignalKind::from($signal['kind']), $signal['title'], $signal['content'], $signal['source_url'], (float) $signal['weight']);
            $count++;
        }

        return $count;
    }

    private static function normalizeUrl(string $url): string
    {
        $url = mb_strtolower(trim($url));
        $url = preg_replace('/#.*$/', '', $url) ?? $url;

        return rtrim($url, '/');
    }
}
