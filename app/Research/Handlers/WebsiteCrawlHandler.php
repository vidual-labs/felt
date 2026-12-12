<?php

declare(strict_types=1);

namespace App\Research\Handlers;

use App\Connectors\Contracts\WebsiteCrawler;
use App\Connectors\Data\CrawledPage;
use App\Enums\DataClassification;
use App\Enums\SignalKind;
use App\Llm\LlmRouter;
use App\Llm\StructuredOutput;
use App\Models\Source;
use App\Research\SignalWriter;
use App\Research\SourceHandler;
use App\Targeting\Locale;

/**
 * Crawls the client's public website and extracts signals with the (cloud) model.
 */
final class WebsiteCrawlHandler implements SourceHandler
{
    public function __construct(
        private readonly WebsiteCrawler $crawler,
        private readonly StructuredOutput $llm,
        private readonly LlmRouter $router,
        private readonly SignalWriter $signals,
    ) {}

    public function usesFake(): bool
    {
        return $this->crawler->isFake() || $this->router->cloud()?->isFake() === true;
    }

    public function handle(Source $source): int
    {
        $project = $source->project;
        $source->reportProgress(15, 'Crawling website');

        $pages = $this->crawler->crawl((string) $source->target, (int) config('felt.crawler.max_pages'));
        if ($pages === []) {
            $source->reportProgress(90, 'No pages could be crawled');

            return 0;
        }

        $source->reportProgress(55, sprintf('Extracting signals from %d page(s)', count($pages)));

        // The website is public data: the cloud model may read it.
        $result = $this->llm->generate('website_signals', [
            'client_name' => $project->client_name,
            'offer_description' => $project->offer_description,
            'language' => Locale::languageName($project->language),
            'pages' => array_map(static fn (CrawledPage $p): array => $p->toArray(), $pages),
        ], DataClassification::Public, schema: 'signals');

        $crawledUrls = array_map(static fn (CrawledPage $p): string => $p->url, $pages);
        $count = 0;
        foreach ((array) $result->data['signals'] as $signal) {
            // Provenance must point to a page we actually crawled.
            $url = in_array($signal['source_url'], $crawledUrls, true) ? (string) $signal['source_url'] : $crawledUrls[0];
            $this->signals->write($source, SignalKind::from($signal['kind']), $signal['title'], $signal['content'], $url, (float) $signal['weight']);
            $count++;
        }

        return $count;
    }
}
