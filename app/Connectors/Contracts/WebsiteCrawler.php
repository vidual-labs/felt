<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

use App\Connectors\Data\CrawledPage;

interface WebsiteCrawler extends Connector
{
    /**
     * Crawl pages of the same host, starting at $url.
     *
     * @return list<CrawledPage>
     */
    public function crawl(string $url, int $maxPages): array;
}
