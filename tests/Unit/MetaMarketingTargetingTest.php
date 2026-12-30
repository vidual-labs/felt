<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Data\ReachEstimate;
use App\Connectors\Data\TargetingOption;
use App\Connectors\Live\MetaMarketingTargeting;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MetaMarketingTargetingTest extends TestCase
{
    private function targeting(): MetaMarketingTargeting
    {
        return new MetaMarketingTargeting($this->app->make(HttpFactory::class), 'meta-token', '123', 'v27.0');
    }

    public function test_search_maps_options_of_the_requested_type(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [
            ['id' => '6003', 'name' => 'Wine', 'type' => 'interests', 'path' => ['Interests', 'Food'], 'audience_size_lower_bound' => 1000, 'audience_size_upper_bound' => '1200'],
            ['id' => 6004, 'name' => 'Wine buyers', 'type' => 'behaviors'],
            ['id' => 6005, 'name' => 'Wine bars'],
        ]])]);

        $this->assertEquals([
            new TargetingOption('6003', 'Wine', 'interests', ['Interests', 'Food'], 1000, 1200),
            new TargetingOption('6005', 'Wine bars', 'interests'),
        ], $this->targeting()->search('wine', 'interests', 5));

        Http::assertSent(static fn (Request $r): bool => str_starts_with($r->url(), 'https://graph.facebook.com/v27.0/act_123/targetingsearch?')
            && $r->hasHeader('Authorization', 'Bearer meta-token')
            && ! str_contains($r->url(), 'meta-token')
            && $r['q'] === 'wine'
            && $r['limit_type'] === 'interests');
    }

    public function test_rows_without_an_id_or_name_are_never_offered_as_options(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [['name' => 'No id'], ['id' => '1'], 'text', ['id' => '2', 'name' => 'Wine']]])]);

        $this->assertEquals([new TargetingOption('2', 'Wine', 'interests')], $this->targeting()->search('wine', 'interests'));
    }

    public function test_locales_are_mapped(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [['key' => '5', 'name' => 'German']]])]);

        $this->assertSame([['key' => 5, 'name' => 'German']], $this->targeting()->locales('German'));
    }

    public function test_the_reach_estimate_is_read_from_the_first_row(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [['estimate_mau_lower_bound' => 85000, 'estimate_mau_upper_bound' => '100000']]])]);

        $this->assertEquals(new ReachEstimate(85_000, 100_000), $this->targeting()->reachEstimate(['age_min' => 18]));
    }

    public function test_a_missing_or_failed_estimate_is_unavailable(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['data' => []])
            ->push(['data' => [['estimate_mau_lower_bound' => 85000]]])
            ->push(['error' => ['code' => 100]], 400)]);

        for ($i = 0; $i < 3; $i++) {
            $this->assertNull($this->targeting()->reachEstimate(['age_min' => 18]));
        }
    }

    public function test_a_failed_search_throws_without_leaking_the_token(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190]], 401)]);

        try {
            $this->targeting()->search('wine', 'interests');
            $this->fail('Expected RequestException.');
        } catch (RequestException $e) {
            $this->assertStringNotContainsString('meta-token', $e->getMessage());
        }
    }
}
