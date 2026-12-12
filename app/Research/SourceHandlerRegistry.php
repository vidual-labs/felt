<?php

declare(strict_types=1);

namespace App\Research;

use App\Enums\SourceType;
use App\Research\Handlers\AdLibraryHandler;
use App\Research\Handlers\GoogleReviewsHandler;
use App\Research\Handlers\KeywordPlannerHandler;
use App\Research\Handlers\WebResearchHandler;
use App\Research\Handlers\WebsiteCrawlHandler;
use Illuminate\Contracts\Container\Container;

final class SourceHandlerRegistry
{
    public function __construct(private readonly Container $container) {}

    public function for(SourceType $type): SourceHandler
    {
        /** @var SourceHandler $handler */
        $handler = $this->container->make(match ($type) {
            SourceType::WebsiteCrawl => WebsiteCrawlHandler::class,
            SourceType::GoogleReviews => GoogleReviewsHandler::class,
            SourceType::MetaAdLibrary => AdLibraryHandler::class,
            SourceType::KeywordPlanner => KeywordPlannerHandler::class,
            SourceType::WebResearch => WebResearchHandler::class,
        });

        return $handler;
    }
}
