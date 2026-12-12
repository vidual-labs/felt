<?php

declare(strict_types=1);

namespace App\Connectors\Fake;

use App\Connectors\Contracts\WebsiteCrawler;
use App\Connectors\Data\CrawledPage;

final class FakeWebsiteCrawler implements WebsiteCrawler
{
    public function isFake(): bool
    {
        return true;
    }

    public function crawl(string $url, int $maxPages): array
    {
        $base = rtrim(preg_match('#^https?://#', $url) === 1 ? $url : 'https://'.$url, '/');
        $host = (string) parse_url($base, PHP_URL_HOST);
        $name = ucfirst(explode('.', preg_replace('/^www\./', '', $host) ?? $host)[0]);

        $pages = [
            new CrawledPage($base, "{$name} – Home", "Welcome to {$name}.", ["Welcome to {$name}", 'What we offer', 'Why customers choose us'], "{$name} is presented on its homepage with its main offer, opening hours and a call to action to get in touch."),
            new CrawledPage($base.'/about', "About {$name}", "The team behind {$name}.", ['Our story', 'Our team', 'Our values'], 'The about page describes the founding story, the team and values such as quality, personal advice and regional roots.'),
            new CrawledPage($base.'/offer', "Offer – {$name}", "Products and services of {$name}.", ['Our offer', 'Prices', 'Book or contact'], 'The offer page lists products and services, indicative prices and a contact form for enquiries and bookings.'),
        ];

        return array_slice($pages, 0, max(1, $maxPages));
    }
}
