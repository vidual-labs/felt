<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Live\LinkedInMarketingTargeting;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LinkedInMarketingTargetingTest extends TestCase
{
    private CacheRepository $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = new CacheRepository(new ArrayStore);
    }

    private function tokenClient(): LinkedInMarketingTargeting
    {
        return new LinkedInMarketingTargeting($this->app->make(HttpFactory::class), $this->cache, '202611', 'li-token');
    }

    private function refreshClient(): LinkedInMarketingTargeting
    {
        return new LinkedInMarketingTargeting(
            $this->app->make(HttpFactory::class), $this->cache, '202611', null, 'client-id', 'client-secret', 'refresh-token',
        );
    }

    public function test_typeahead_sends_the_versioned_headers_and_keeps_the_token_out_of_the_url(): void
    {
        Http::fake(['api.linkedin.com/*' => Http::response(['elements' => [
            ['urn' => 'urn:li:title:123', 'name' => 'Warehouse Manager', 'facetUrn' => 'urn:li:adTargetingFacet:titles'],
            ['urn' => 'urn:li:title:124', 'name' => 'Warehouse Supervisor'],
            ['name' => 'Missing urn'],
        ]])]);

        $result = $this->tokenClient()->search('titles', ' Lagerleiter ', 5);

        $this->assertCount(2, $result);
        $this->assertSame('urn:li:title:123', $result[0]->urn);
        $this->assertSame('Warehouse Manager', $result[0]->name);
        $this->assertSame('titles', $result[0]->facet);

        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://api.linkedin.com/rest/adTargetingEntities?')
            && $r->method() === 'GET'
            && $r->hasHeader('Authorization', 'Bearer li-token')
            && $r->hasHeader('LinkedIn-Version', '202611')
            && $r->hasHeader('X-Restli-Protocol-Version', '2.0.0')
            && ! str_contains($r->url(), 'li-token')
            && $r['q'] === 'typeahead'
            && $r['facet'] === 'urn:li:adTargetingFacet:titles'
            && $r['query'] === 'Lagerleiter'
            && $r['queryVersion'] === 'QUERY_USES_URNS');
    }

    public function test_an_empty_query_does_not_call_the_api(): void
    {
        Http::fake();

        $this->assertSame([], $this->tokenClient()->search('skills', '   '));
        Http::assertNothingSent();
    }

    public function test_listed_facets_are_fetched_once_per_instance(): void
    {
        Http::fake(['api.linkedin.com/*' => Http::response(['elements' => [
            ['urn' => 'urn:li:seniority:6', 'name' => 'Manager'],
            ['urn' => 'urn:li:seniority:7', 'name' => 'Director'],
        ]])]);

        $targeting = $this->tokenClient();
        $first = $targeting->entities('seniorities');
        $second = $targeting->entities('seniorities');

        $this->assertCount(2, $first);
        $this->assertEquals($first, $second);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r): bool => $r['q'] === 'adTargetingFacet'
            && $r['facet'] === 'urn:li:adTargetingFacet:seniorities');
    }

    public function test_audience_count_uses_restli_encoded_criteria(): void
    {
        Http::fake(['api.linkedin.com/*' => Http::response(['elements' => [['total' => 48_200, 'active' => 0]]])]);

        $count = $this->tokenClient()->audienceCount([
            'include' => [
                ['locations' => ['urn:li:geo:101282230']],
                ['titles' => ['urn:li:title:123'], 'skills' => ['urn:li:skill:9'], 'jobFunctions' => []],
            ],
            'exclude' => ['titles' => ['urn:li:title:777']],
        ]);

        $this->assertSame(48_200, $count);

        $expected = '(include:(and:List('
            .'(or:(urn%3Ali%3AadTargetingFacet%3Alocations:List(urn%3Ali%3Ageo%3A101282230))),'
            .'(or:(urn%3Ali%3AadTargetingFacet%3Atitles:List(urn%3Ali%3Atitle%3A123),urn%3Ali%3AadTargetingFacet%3Askills:List(urn%3Ali%3Askill%3A9)))'
            .')),exclude:(or:(urn%3Ali%3AadTargetingFacet%3Atitles:List(urn%3Ali%3Atitle%3A777))))';

        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://api.linkedin.com/rest/audienceCounts?q=targetingCriteriaV2&targetingCriteria='.$expected);
    }

    public function test_a_failed_audience_count_is_null_not_an_exception(): void
    {
        Http::fake(['api.linkedin.com/*' => Http::response(['message' => 'Not enough permissions'], 403)]);

        $this->assertNull($this->tokenClient()->audienceCount(['include' => [['locations' => ['urn:li:geo:1']]], 'exclude' => []]));
    }

    public function test_the_access_token_is_fetched_with_the_refresh_token_and_cached(): void
    {
        Http::fake([
            'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'fresh-token', 'expires_in' => 5_184_000]),
            'api.linkedin.com/*' => Http::response(['elements' => []]),
        ]);

        $targeting = $this->refreshClient();
        $targeting->search('skills', 'Intralogistik');
        $targeting->search('skills', 'Lagerlogistik');

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://www.linkedin.com/oauth/v2/accessToken'
            && $r->method() === 'POST'
            && $r['grant_type'] === 'refresh_token'
            && $r['refresh_token'] === 'refresh-token'
            && $r['client_id'] === 'client-id');
        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://api.linkedin.com/')
            && $r->hasHeader('Authorization', 'Bearer fresh-token'));
        $this->assertSame('fresh-token', $this->cache->get('felt:linkedin:access-token'));
    }

    public function test_a_401_refreshes_the_token_once_and_retries(): void
    {
        $this->cache->put('felt:linkedin:access-token', 'revoked-token', 3600);

        Http::fake([
            'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'new-token', 'expires_in' => 3600]),
            'api.linkedin.com/*' => function (Request $r) {
                return $r->hasHeader('Authorization', 'Bearer new-token')
                    ? Http::response(['elements' => [['urn' => 'urn:li:skill:9', 'name' => 'Intralogistics']]])
                    : Http::response(['message' => 'Expired'], 401);
            },
        ]);

        $result = $this->refreshClient()->search('skills', 'Intralogistik');

        $this->assertSame('urn:li:skill:9', $result[0]->urn);
        $this->assertSame('new-token', $this->cache->get('felt:linkedin:access-token'));
    }

    public function test_without_refresh_credentials_a_401_is_not_retried(): void
    {
        Http::fake(['api.linkedin.com/*' => Http::response(['message' => 'Expired'], 401)]);

        $this->expectException(RequestException::class);
        try {
            $this->tokenClient()->search('titles', 'Lagerleiter');
        } finally {
            Http::assertSentCount(1);
        }
    }
}
