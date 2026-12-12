<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Live\GoogleAdsKeywordPlanner;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GoogleAdsKeywordPlannerTest extends TestCase
{
    private const ADS_BASE = 'https://googleads.googleapis.com/v21/customers/1234567890';

    private function planner(?string $loginCustomerId = '9876543210', ?Repository $cache = null): GoogleAdsKeywordPlanner
    {
        return new GoogleAdsKeywordPlanner(
            http: $this->app->make(HttpFactory::class),
            cache: $cache ?? new Repository(new ArrayStore),
            developerToken: 'dev-token',
            clientId: 'client-id',
            clientSecret: 'client-secret',
            refreshToken: 'refresh-token',
            customerId: '1234567890',
            loginCustomerId: $loginCustomerId,
            apiVersion: 'v21',
        );
    }

    private function fakeOauth(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.access', 'expires_in' => 3599, 'token_type' => 'Bearer']),
            self::ADS_BASE.':generateKeywordIdeas' => Http::response(['results' => [
                ['text' => 'weinbar wien', 'keywordIdeaMetrics' => [
                    'avgMonthlySearches' => '1900',
                    'competition' => 'MEDIUM',
                    'competitionIndex' => '42',
                    'lowTopOfPageBidMicros' => '450000',
                    'highTopOfPageBidMicros' => '1234567',
                ]],
                ['text' => 'naturwein kaufen', 'keywordIdeaMetrics' => ['avgMonthlySearches' => '320', 'competition' => 'HIGH']],
                ['text' => 'orange wine'],
            ], 'totalSize' => '3']),
            self::ADS_BASE.':generateKeywordHistoricalMetrics' => Http::response(['results' => [
                ['text' => 'Weinbar Wien', 'keywordMetrics' => [
                    'avgMonthlySearches' => '2400',
                    'competition' => 'LOW',
                    'lowTopOfPageBidMicros' => '300000',
                    'highTopOfPageBidMicros' => '980000',
                ]],
                ['text' => 'wein bar', 'keywordMetrics' => ['competition' => 'SOMETHING_NEW']],
            ]]),
        ]);
    }

    public function test_ideas_request_uses_oauth_bearer_token_and_developer_token_headers(): void
    {
        $this->fakeOauth();

        $this->planner()->ideas(['weinbar wien', 'naturwein'], 'https://example.at', [1009, 2040], 1001, 25);

        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://oauth2.googleapis.com/token'
            && $r->method() === 'POST'
            && $r->isForm()
            && $r['grant_type'] === 'refresh_token'
            && $r['client_id'] === 'client-id'
            && $r['client_secret'] === 'client-secret'
            && $r['refresh_token'] === 'refresh-token');

        Http::assertSent(fn (Request $r): bool => $r->url() === self::ADS_BASE.':generateKeywordIdeas'
            && $r->method() === 'POST'
            && $r->hasHeader('Authorization', 'Bearer ya29.access')
            && $r->hasHeader('developer-token', 'dev-token')
            && $r->hasHeader('login-customer-id', '9876543210')
            && $r['language'] === 'languageConstants/1001'
            && $r['geoTargetConstants'] === ['geoTargetConstants/1009', 'geoTargetConstants/2040']
            && $r['keywordPlanNetwork'] === 'GOOGLE_SEARCH'
            && $r['pageSize'] === 25
            && $r['keywordAndUrlSeed'] === ['url' => 'https://example.at', 'keywords' => ['weinbar wien', 'naturwein']]);

        // No credential ever travels in a query string.
        Http::assertNotSent(fn (Request $r): bool => parse_url($r->url(), PHP_URL_QUERY) !== null);
        Http::assertSentCount(2);
    }

    public function test_ideas_picks_the_seed_type_and_caps_keyword_seeds_at_twenty(): void
    {
        $this->fakeOauth();
        $planner = $this->planner();

        $seeds = array_map(static fn (int $i): string => 'seed '.$i, range(1, 25));
        $planner->ideas($seeds, null, [2276], 1001);
        $planner->ideas([], 'https://example.de', [2276], 1001);

        Http::assertSent(function (Request $r): bool {
            /** @var array<string, mixed> $seed */
            $seed = $r['keywordSeed'] ?? [];

            return str_ends_with($r->url(), ':generateKeywordIdeas')
                && ! isset($r['urlSeed'], $r['keywordAndUrlSeed'])
                && $r['pageSize'] === 30
                && is_array($seed['keywords'] ?? null)
                && count($seed['keywords']) === 20
                && $seed['keywords'][19] === 'seed 20';
        });
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), ':generateKeywordIdeas')
            && ($r->data()['urlSeed'] ?? null) === ['url' => 'https://example.de']
            && ! isset($r['keywordSeed']));

        // The access token is cached: one OAuth call for two Ads calls.
        Http::assertSentCount(3);
    }

    public function test_ideas_without_seeds_or_url_sends_nothing(): void
    {
        Http::fake();

        $this->assertSame([], $this->planner()->ideas([], null, [2276], 1001));
        $this->assertSame([], $this->planner()->metrics([], [2276], 1001));
        Http::assertNothingSent();
    }

    public function test_login_customer_id_header_is_omitted_when_not_configured(): void
    {
        $this->fakeOauth();

        $this->planner(loginCustomerId: null)->ideas(['wein'], null, [2276], 1001);

        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), ':generateKeywordIdeas')
            && $r->hasHeader('developer-token', 'dev-token')
            && ! $r->hasHeader('login-customer-id'));
    }

    public function test_ideas_response_is_mapped_to_keyword_ideas(): void
    {
        $this->fakeOauth();

        $ideas = $this->planner()->ideas(['weinbar wien'], null, [1009], 1001);

        $this->assertCount(3, $ideas);
        $this->assertSame('weinbar wien', $ideas[0]->text);
        $this->assertSame(1900, $ideas[0]->avgMonthlySearches);
        $this->assertSame('MEDIUM', $ideas[0]->competition);
        $this->assertSame(0.45, $ideas[0]->cpcLow);
        $this->assertSame(1.23, $ideas[0]->cpcHigh);

        $this->assertSame('naturwein kaufen', $ideas[1]->text);
        $this->assertSame(320, $ideas[1]->avgMonthlySearches);
        $this->assertSame('HIGH', $ideas[1]->competition);
        $this->assertNull($ideas[1]->cpcLow);
        $this->assertNull($ideas[1]->cpcHigh);

        // A row without metrics degrades to zero volume and unspecified competition.
        $this->assertSame('orange wine', $ideas[2]->text);
        $this->assertSame(0, $ideas[2]->avgMonthlySearches);
        $this->assertSame('UNSPECIFIED', $ideas[2]->competition);
    }

    public function test_metrics_are_keyed_by_lowercased_keyword(): void
    {
        $this->fakeOauth();

        $metrics = $this->planner()->metrics(['Weinbar Wien', 'wein bar'], [1009], 1001);

        Http::assertSent(fn (Request $r): bool => $r->url() === self::ADS_BASE.':generateKeywordHistoricalMetrics'
            && $r->hasHeader('Authorization', 'Bearer ya29.access')
            && $r['keywords'] === ['Weinbar Wien', 'wein bar']
            && $r['language'] === 'languageConstants/1001'
            && $r['geoTargetConstants'] === ['geoTargetConstants/1009']
            && ! isset($r['pageSize']));

        $this->assertSame(['weinbar wien', 'wein bar'], array_keys($metrics));
        $this->assertSame('Weinbar Wien', $metrics['weinbar wien']->text);
        $this->assertSame(2400, $metrics['weinbar wien']->avgMonthlySearches);
        $this->assertSame('LOW', $metrics['weinbar wien']->competition);
        $this->assertSame(0.3, $metrics['weinbar wien']->cpcLow);
        $this->assertSame(0.98, $metrics['weinbar wien']->cpcHigh);
        $this->assertSame('UNSPECIFIED', $metrics['wein bar']->competition);
        $this->assertSame(0, $metrics['wein bar']->avgMonthlySearches);
        $this->assertSame('EUR', $this->planner()->currency());
        $this->assertFalse($this->planner()->isFake());
    }

    public function test_an_ads_api_error_throws_a_request_exception(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.access']),
            'googleads.googleapis.com/*' => Http::response(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'Request contains an invalid argument.']], 400),
        ]);

        try {
            $this->planner()->ideas(['wein'], null, [2276], 1001);
            $this->fail('Expected RequestException.');
        } catch (RequestException $e) {
            $this->assertSame(400, $e->response->status());
            $this->assertStringNotContainsString('dev-token', $e->getMessage());
            $this->assertStringNotContainsString('ya29.access', $e->getMessage());
        }
    }

    public function test_an_oauth_failure_throws_before_the_ads_api_is_called(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400),
            'googleads.googleapis.com/*' => Http::response(['results' => []]),
        ]);

        try {
            $this->planner()->metrics(['wein'], [2276], 1001);
            $this->fail('Expected RequestException.');
        } catch (RequestException $e) {
            $this->assertSame(400, $e->response->status());
        }

        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'googleads.googleapis.com'));
    }

    public function test_an_oauth_answer_without_a_token_is_an_error_and_is_not_cached(): void
    {
        $cache = new Repository(new ArrayStore);
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['token_type' => 'Bearer'])]);

        try {
            $this->planner(cache: $cache)->ideas(['weinbar'], null, [2040], 1001);
            $this->fail('An empty token must not be used.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('without an access token', $e->getMessage());
        }
        $this->assertFalse($cache->has('felt:google-ads:access-token'));
        Http::assertSentCount(1);
    }

    public function test_a_rejected_token_is_forgotten_and_the_cache_follows_expires_in(): void
    {
        $cache = new Repository(new ArrayStore);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push(['access_token' => 'ya29.access', 'expires_in' => 600])
                ->push(['access_token' => 'ya29.second', 'expires_in' => 600]),
            self::ADS_BASE.':generateKeywordIdeas' => Http::sequence()
                ->push(['error' => ['code' => 401]], 401)
                ->push(['results' => [['text' => 'weinbar'], ['keywordIdeaMetrics' => []]]]),
        ]);

        try {
            $this->planner(cache: $cache)->ideas(['weinbar'], null, [2040], 1001);
        } catch (RequestException) {
        }
        $this->assertFalse($cache->has('felt:google-ads:access-token'), 'a 401 drops the cached token');

        $ideas = $this->planner(cache: $cache)->ideas(['weinbar'], null, [2040], 1001);

        $this->assertCount(1, $ideas, 'rows without text are skipped');
        $this->assertSame('ya29.second', $cache->get('felt:google-ads:access-token'));
        $this->travel(301)->seconds();
        $this->assertFalse($cache->has('felt:google-ads:access-token'), 'cached for expires_in minus five minutes');
    }
}
