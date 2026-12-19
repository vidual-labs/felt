<?php

declare(strict_types=1);

namespace App\Support;

use App\Connectors\Contracts\AdLibrary;
use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Contracts\ReviewsProvider;
use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Contracts\WebsiteCrawler;
use App\Llm\LlmRouter;
use Illuminate\Contracts\Container\Container;

/**
 * Reports which connectors and models run live and which run on fakes.
 * Used for the spec provenance block and the "demo data" hint in the UI.
 */
final class RuntimeMode
{
    public function __construct(private readonly Container $container) {}

    /**
     * @return array<string, bool> connector name => is fake
     */
    public function connectors(): array
    {
        return [
            'meta_targeting' => $this->container->make(MetaTargeting::class)->isFake(),
            'meta_ad_library' => $this->container->make(AdLibrary::class)->isFake(),
            'google_keyword_planner' => $this->container->make(KeywordPlanner::class)->isFake(),
            'linkedin_targeting' => $this->container->make(LinkedInTargeting::class)->isFake(),
            'tiktok_targeting' => $this->container->make(TikTokTargeting::class)->isFake(),
            'google_places' => $this->container->make(ReviewsProvider::class)->isFake(),
            'website_crawler' => $this->container->make(WebsiteCrawler::class)->isFake(),
        ];
    }

    /**
     * @return array{cloud: string, local: string, cloud_fake: bool, local_fake: bool}
     */
    public function llm(): array
    {
        $router = $this->container->make(LlmRouter::class);
        $cloud = $router->cloud();
        $local = $router->local();

        return [
            'cloud' => $cloud?->name() ?? 'none',
            'local' => $local?->name() ?? 'none',
            'cloud_fake' => $cloud === null || $cloud->isFake(),
            'local_fake' => $local === null || $local->isFake(),
        ];
    }

    public function usesFakes(): bool
    {
        $llm = $this->llm();

        // A fake LinkedIn or TikTok connector on an otherwise live install is never used (see linkedInUsable()).
        $connectors = $this->connectors();
        if (! $this->linkedInUsable()) {
            unset($connectors['linkedin_targeting']);
        }
        if (! $this->tikTokUsable()) {
            unset($connectors['tiktok_targeting']);
        }

        return in_array(true, $connectors, true) || $llm['cloud_fake'] || $llm['local_fake'];
    }

    /**
     * Whether LinkedIn targeting can be built: with live LinkedIn access, or on a demo install where Meta
     * targeting is fake as well. A live install without LinkedIn keys must not ship invented LinkedIn URNs.
     */
    public function linkedInUsable(): bool
    {
        return ! $this->container->make(LinkedInTargeting::class)->isFake()
            || (bool) config('felt.fake_connectors')
            || $this->container->make(MetaTargeting::class)->isFake();
    }

    /**
     * Whether TikTok targeting can be built: with live TikTok access, or on a demo install where Meta
     * targeting is fake as well. A live install without TikTok keys must not ship invented TikTok ids.
     */
    public function tikTokUsable(): bool
    {
        return ! $this->container->make(TikTokTargeting::class)->isFake()
            || (bool) config('felt.fake_connectors')
            || $this->container->make(MetaTargeting::class)->isFake();
    }

    public function summary(): string
    {
        $fake = array_keys(array_filter($this->connectors()));
        $llm = $this->llm();
        if ($llm['cloud_fake']) {
            $fake[] = 'cloud model';
        }
        if ($llm['local_fake']) {
            $fake[] = 'local model';
        }

        return $fake === [] ? 'All connectors live.' : 'Running on fakes: '.str_replace('_', ' ', implode(', ', $fake)).'.';
    }

    /**
     * @return array{uses_fakes: bool, llm: array{cloud: string, local: string}, connectors: array<string, string>}
     */
    public function provenance(): array
    {
        $llm = $this->llm();

        return [
            'uses_fakes' => $this->usesFakes(),
            'llm' => ['cloud' => $llm['cloud'], 'local' => $llm['local']],
            'connectors' => array_map(static fn (bool $fake): string => $fake ? 'fake' : 'live', $this->connectors()),
        ];
    }
}
