<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Live\HttpWebsiteCrawler;
use App\Support\PublicUrl;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class HttpWebsiteCrawlerTest extends TestCase
{
    /** @param array<string, list<string>> $dns */
    private function crawler(array $dns = []): HttpWebsiteCrawler
    {
        $resolver = static fn (string $host): array => $dns[$host] ?? ['93.184.215.14'];

        return new HttpWebsiteCrawler($this->app->make(HttpFactory::class), 5, 'feltbot-test', new PublicUrl($resolver));
    }

    public function test_it_crawls_same_host_pages_and_honours_robots_txt(): void
    {
        Http::fake([
            'https://example.de/robots.txt' => Http::response("User-agent: *\nDisallow: /intern", 200),
            'https://example.de/ueber-uns' => Http::response('<html><title>Über uns</title><body><h1>Team</h1><p>Seit 1999.</p></body></html>', 200, ['Content-Type' => 'text/html']),
            'https://example.de' => Http::response('<html><title>Start</title><body><h1>Weinbar</h1><a href="/ueber-uns">Über</a><a href="/intern/x">Intern</a><a href="https://other.example/">Other</a></body></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $pages = $this->crawler()->crawl('https://example.de', 5);

        $this->assertSame(['https://example.de', 'https://example.de/ueber-uns'], array_map(fn ($p) => $p->url, $pages));
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/intern') || str_contains($r->url(), 'other.example'));
    }

    public function test_it_follows_a_redirect_to_the_www_host(): void
    {
        Http::fake([
            'https://example.de' => Http::response('', 301, ['Location' => 'https://www.example.de/']),
            'https://www.example.de/robots.txt' => Http::response('', 404),
            'https://www.example.de*' => Http::response('<html><title>WWW</title><body>Hallo</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $pages = $this->crawler()->crawl('example.de', 3);

        $this->assertCount(1, $pages);
        $this->assertSame('WWW', $pages[0]->title);
    }

    public function test_it_never_fetches_internal_addresses(): void
    {
        Http::fake(); // any request would be recorded; preventStrayRequests is on as well

        $crawler = $this->crawler(['intranet.example' => ['10.0.0.5'], 'db' => ['172.18.0.2']]);

        $this->assertSame([], $crawler->crawl('http://169.254.169.254/latest/meta-data', 3));
        $this->assertSame([], $crawler->crawl('http://127.0.0.1', 3));
        $this->assertSame([], $crawler->crawl('https://intranet.example', 3));
        $this->assertSame([], $crawler->crawl('http://db:5432', 3));
        $this->assertSame([], $crawler->crawl('http://localhost', 3));
        Http::assertNothingSent();
    }

    public function test_a_redirect_into_the_internal_network_is_not_followed(): void
    {
        Http::fake([
            'https://example.de' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
            '*' => Http::response('secret', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertSame([], $this->crawler()->crawl('https://example.de', 3));
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '169.254'));
    }

    public function test_public_url_rules(): void
    {
        $url = new PublicUrl(static fn (string $host): array => ['93.184.215.14']);

        $this->assertTrue($url->allows('https://example.de/page'));
        $this->assertFalse($url->allows('ftp://example.de'));
        $this->assertFalse($url->allows('https://example.de:8080'));
        $this->assertFalse($url->allows('https://user:pw@example.de'));
        $this->assertFalse($url->allows('http://[::1]/'));
        $this->assertFalse($url->allows('http://100.64.1.1/'));
        $this->assertFalse(PublicUrl::isPublicIp('192.168.1.10'));
        $this->assertTrue(PublicUrl::isPublicIp('8.8.8.8'));
    }

    /**
     * IPv6 forms that embed an IPv4 address reach that IPv4 host, so they must not slip past the check.
     */
    public function test_ipv6_forms_of_internal_addresses_are_blocked(): void
    {
        foreach ([
            '::ffff:127.0.0.1', '::ffff:169.254.169.254', '::ffff:7f00:1', '0:0:0:0:0:ffff:10.0.0.1', '::127.0.0.1',
            '64:ff9b::a9fe:a9fe', '2002:7f00:1::1', '2001:0:4136:e378:8000:63bf:3fff:fdd2', 'fec0::1', 'ff02::1',
            '198.18.0.1', '192.0.0.1', '224.0.0.1', '0.0.0.0', 'not-an-ip',
        ] as $ip) {
            $this->assertFalse(PublicUrl::isPublicIp($ip), $ip);
        }

        foreach (['93.184.215.14', '1.1.1.1', '::ffff:8.8.8.8', '2a00:1450:4001:80b::200e', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(PublicUrl::isPublicIp($ip), $ip);
        }

        $url = new PublicUrl(static fn (string $host): array => ['::ffff:169.254.169.254']);
        $this->assertFalse($url->allows('http://[::ffff:169.254.169.254]/latest/meta-data/'));
        $this->assertFalse($url->allows('https://rebind.example/'));
    }
}
