<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\WebsiteCrawler;
use App\Connectors\Data\CrawledPage;
use App\Support\PublicUrl;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Small same-host crawler for the client's public website. Honours robots.txt (User-agent: *).
 * Only fetches public addresses (see PublicUrl), follows redirects manually so every hop is checked,
 * pins the connection to the checked IP and caps the response size.
 */
final class HttpWebsiteCrawler implements WebsiteCrawler
{
    /** Paths that usually describe offer and audience; crawled first. */
    private const PRIORITY = [
        'about', 'ueber', 'uber', 'leistung', 'angebot', 'service', 'product', 'produkt', 'loesung',
        'solution', 'team', 'karriere', 'career', 'jobs', 'preise', 'pricing', 'kunden', 'referenz', 'menu', 'speisekarte',
    ];

    private const MAX_BYTES = 2_000_000;

    private const MAX_REDIRECTS = 3;

    private readonly PublicUrl $publicUrl;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly int $timeout = 15,
        private readonly string $userAgent = 'feltbot/0.1',
        ?PublicUrl $publicUrl = null,
    ) {
        $this->publicUrl = $publicUrl ?? new PublicUrl;
    }

    public function isFake(): bool
    {
        return false;
    }

    public function crawl(string $url, int $maxPages): array
    {
        // Fetch the start page first: redirects (http → https, example.de → www.example.de) decide the host.
        [$start, $html] = $this->fetch($this->normalize($url));
        $host = parse_url($start, PHP_URL_HOST);
        if ($html === null || ! is_string($host)) {
            return [];
        }

        $disallowed = $this->disallowedPaths($start);
        if ($this->isDisallowed($start, $disallowed)) {
            return [];
        }

        $queue = [];
        $seen = [$start => true];
        $pages = [];
        $current = $start;

        while (count($pages) < $maxPages) {
            if ($html !== null) {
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

            $current = array_shift($queue);
            if ($current === null) {
                break;
            }
            if ($this->isDisallowed($current, $disallowed)) {
                $html = null;

                continue;
            }
            [$final, $html] = $this->fetch($current);
            if (parse_url($final, PHP_URL_HOST) !== $host) {
                $html = null;
            }
            $current = $final;
        }

        return $pages;
    }

    /**
     * @return array{0: string, 1: string|null} final URL after redirects, HTML body or null
     */
    private function fetch(string $url): array
    {
        [$final, $response] = $this->get($url, ['Accept' => 'text/html']);
        if ($response === null || ! str_contains((string) $response->header('Content-Type'), 'html')) {
            return [$final, null];
        }

        return [$final, $response->body()];
    }

    /**
     * GET a public URL. Redirects are followed by hand so each hop passes the PublicUrl check.
     *
     * @param  array<string, string>  $headers
     * @return array{0: string, 1: Response|null} final URL and the successful response, if any
     */
    private function get(string $url, array $headers = []): array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $ip = $this->publicUrl->resolve($url);
            $host = parse_url($url, PHP_URL_HOST);
            if ($ip === null || ! is_string($host)) {
                return [$url, null];
            }
            $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with(strtolower($url), 'https:') ? 443 : 80);

            try {
                $response = $this->http->timeout($this->timeout)
                    ->withUserAgent($this->userAgent)
                    ->withHeaders($headers)
                    ->withOptions([
                        'allow_redirects' => false,
                        // Connect to the address that was checked (no DNS rebinding between check and request).
                        'curl' => [CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $host, $port, str_contains($ip, ':') ? '['.$ip.']' : $ip)]],
                        'progress' => static function (int $total, int $downloaded): void {
                            if ($downloaded > self::MAX_BYTES) {
                                throw new RuntimeException('Response too large.');
                            }
                        },
                    ])
                    ->get($url);
            } catch (ConnectionException|RequestException|RuntimeException) {
                return [$url, null];
            }

            if ($response->redirect()) {
                $location = $response->header('Location');
                $next = $location !== '' ? $this->resolve($url, $location) : null;
                if ($next === null) {
                    return [$url, null];
                }
                $url = $next;

                continue;
            }

            return [$url, $response->successful() ? $response : null];
        }

        return [$url, null];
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

        $title = self::evaluate($xpath, 'string(//title)');
        $description = self::evaluate($xpath, 'string(//meta[@name="description"]/@content)');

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

        [, $response] = $this->get($robots);
        if ($response === null) {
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

    /** The trimmed result of an XPath string() expression. */
    private static function evaluate(DOMXPath $xpath, string $expression): string
    {
        $value = $xpath->evaluate($expression);

        return is_string($value) ? trim($value) : '';
    }
}
