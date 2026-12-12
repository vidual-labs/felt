<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\WebsiteCrawler;
use App\Connectors\Data\CrawledPage;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Str;

/**
 * Small same-host crawler for the client's public website. Honours robots.txt (User-agent: *).
 */
final class HttpWebsiteCrawler implements WebsiteCrawler
{
    /** Paths that usually describe offer and audience; crawled first. */
    private const PRIORITY = [
        'about', 'ueber', 'uber', 'leistung', 'angebot', 'service', 'product', 'produkt', 'loesung',
        'solution', 'team', 'karriere', 'career', 'jobs', 'preise', 'pricing', 'kunden', 'referenz', 'menu', 'speisekarte',
    ];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly int $timeout = 15,
        private readonly string $userAgent = 'feltbot/0.1',
    ) {}

    public function isFake(): bool
    {
        return false;
    }

    public function crawl(string $url, int $maxPages): array
    {
        $start = $this->normalize($url);
        $host = parse_url($start, PHP_URL_HOST);
        if (! is_string($host)) {
            return [];
        }

        $disallowed = $this->disallowedPaths($start);
        $queue = [$start];
        $seen = [$start => true];
        $pages = [];

        while ($queue !== [] && count($pages) < $maxPages) {
            $current = array_shift($queue);
            if ($this->isDisallowed($current, $disallowed)) {
                continue;
            }

            $html = $this->fetch($current);
            if ($html === null) {
                continue;
            }

            [$page, $links] = $this->parse($current, $html, $host);
            $pages[] = $page;

            foreach ($links as $link) {
                if (! isset($seen[$link])) {
                    $seen[$link] = true;
                    $queue[] = $link;
                }
            }
            usort($queue, fn (string $a, string $b): int => $this->priority($b) <=> $this->priority($a));
        }

        return $pages;
    }

    private function fetch(string $url): ?string
    {
        try {
            $response = $this->http->timeout($this->timeout)
                ->withUserAgent($this->userAgent)
                ->withHeaders(['Accept' => 'text/html'])
                ->get($url);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful() || ! str_contains((string) $response->header('Content-Type'), 'html')) {
            return null;
        }

        return $response->body();
    }

    /**
     * @return array{0: CrawledPage, 1: list<string>}
     */
    private function parse(string $url, string $html, string $host): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $title = trim((string) $xpath->evaluate('string(//title)'));
        $description = trim((string) $xpath->evaluate('string(//meta[@name="description"]/@content)'));

        $headings = [];
        foreach ($xpath->query('//h1|//h2|//h3') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $text = $this->clean($node->textContent);
            if ($text !== '' && mb_strlen($text) < 160) {
                $headings[] = $text;
            }
        }

        foreach ($xpath->query('//script|//style|//noscript|//nav|//footer|//header|//svg|//form') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $node->parentNode?->removeChild($node);
            }
        }
        $bodies = $xpath->query('//body');
        $body = $bodies !== false ? $bodies->item(0) : null;
        $text = $this->clean($body instanceof DOMElement ? $body->textContent : '');

        $links = [];
        foreach ($xpath->query('//a[@href]') ?: [] as $anchor) {
            if (! $anchor instanceof DOMElement) {
                continue;
            }
            $link = $this->resolve($url, $anchor->getAttribute('href'));
            if ($link !== null && parse_url($link, PHP_URL_HOST) === $host) {
                $links[] = $link;
            }
        }

        return [new CrawledPage($url, $title, $description, array_values(array_unique($headings)), $text), array_values(array_unique($links))];
    }

    private function resolve(string $base, string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|javascript):/i', $href) === 1) {
            return null;
        }
        if (preg_match('/\.(pdf|jpe?g|png|gif|webp|svg|zip|docx?|xlsx?|mp4|mp3)(\?|$)/i', $href) === 1) {
            return null;
        }

        if (! preg_match('#^https?://#i', $href)) {
            $parts = parse_url($base);
            $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
            $href = str_starts_with($href, '/')
                ? $origin.$href
                : $origin.rtrim(dirname($parts['path'] ?? '/'), '/').'/'.$href;
        }

        return $this->normalize($href);
    }

    private function normalize(string $url): string
    {
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }
        $url = (string) preg_replace('/#.*$/', '', $url);

        return rtrim($url, '/');
    }

    private function priority(string $url): int
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        return Str::contains($path, self::PRIORITY) ? 1 : 0;
    }

    /**
     * @return list<string>
     */
    private function disallowedPaths(string $start): array
    {
        $parts = parse_url($start);
        $robots = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').'/robots.txt';

        try {
            $response = $this->http->timeout($this->timeout)->withUserAgent($this->userAgent)->get($robots);
        } catch (ConnectionException) {
            return [];
        }
        if (! $response->successful()) {
            return [];
        }

        $disallowed = [];
        $applies = false;
        foreach (preg_split('/\R/', $response->body()) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m) === 1) {
                $applies = trim($m[1]) === '*';
            } elseif ($applies && preg_match('/^disallow:\s*(\S+)/i', $line, $m) === 1) {
                $disallowed[] = $m[1];
            }
        }

        return $disallowed;
    }

    /**
     * @param  list<string>  $disallowed
     */
    private function isDisallowed(string $url, array $disallowed): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $path = $path === '' ? '/' : $path;
        foreach ($disallowed as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
