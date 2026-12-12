<?php

declare(strict_types=1);

namespace App\Enums;

enum SourceType: string
{
    use HasOptions;

    case WebsiteCrawl = 'website_crawl';
    case GoogleReviews = 'google_reviews';
    case MetaAdLibrary = 'meta_ad_library';
    case KeywordPlanner = 'keyword_planner';
    case WebResearch = 'web_research';

    public function label(): string
    {
        return match ($this) {
            self::WebsiteCrawl => 'Website crawl',
            self::GoogleReviews => 'Google reviews',
            self::MetaAdLibrary => 'Meta Ad Library',
            self::KeywordPlanner => 'Keyword Planner',
            self::WebResearch => 'Web research',
        };
    }
}
