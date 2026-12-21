<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Live\TikTokMarketingTargeting;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class TikTokMarketingTargetingTest extends TestCase
{
    private CacheRepository $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = new CacheRepository(new ArrayStore);
    }

    private function client(): TikTokMarketingTargeting
    {
        return new TikTokMarketingTargeting($this->app->make(HttpFactory::class), $this->cache, 'tt-token', '7012345678901234567');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function ok(array $data): array
    {
        return ['code' => 0, 'message' => 'OK', 'request_id' => 'req-1', 'data' => $data];
    }

    public function test_interest_categories_send_the_token_in_the_header_and_are_cached(): void
    {
        Http::fake(['business-api.tiktok.com/*' => Http::response(self::ok(['interest_categories' => [
            ['interest_category_id' => '15000000', 'interest_category_name' => 'Food & Beverage', 'level' => 1],
            ['id' => '15010000', 'name' => 'Cooking'],
            ['interest_category_name' => 'Missing id'],
        ]]))]);

        $client = $this->client();
        $result = $client->interestCategories();

        $this->assertSame([['15000000', 'Food & Beverage', 'interest'], ['15010000', 'Cooking', 'interest']], array_map(static fn ($o) => [$o->id, $o->name, $o->type], $result));
        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://business-api.tiktok.com/open_api/v1.3/tool/interest_category/')
                && $request->hasHeader('Access-Token', 'tt-token')
                && $request['advertiser_id'] === '7012345678901234567'
                && (int) $request['version'] === 2
                && ! str_contains($request->url(), 'tt-token');
        });

        // The second call is served from the cache.
        $this->assertCount(2, $client->interestCategories());
        Http::assertSentCount(1);
    }

    public function test_action_categories_are_split_by_scene(): void
    {
        Http::fake(['business-api.tiktok.com/*' => Http::response(self::ok(['action_categories' => [
            ['action_category_id' => '101', 'name' => 'Food & Drink', 'action_scene' => 'VIDEO_RELATED'],
            ['action_category_id' => '201', 'name' => 'Food & Drink', 'action_scene' => 'CREATOR_RELATED'],
            ['action_category_id' => '301', 'name' => 'Food & Drink', 'action_scene' => 'HASHTAG_RELATED'],
        ]]))]);

        $client = $this->client();
        $this->assertSame(['101'], array_map(static fn ($o) => $o->id, $client->actionCategories('video_interaction')));
        $this->assertSame(['201'], array_map(static fn ($o) => $o->id, $client->actionCategories('creator_interaction')));
        $this->assertSame('creator_interaction', $client->actionCategories('creator_interaction')[0]->type);
        $this->assertSame([], $client->actionCategories('hashtag'));
    }

    public function test_locations_map_levels_and_country_codes(): void
    {
        Http::fake(['business-api.tiktok.com/*' => Http::response(self::ok(['region_info' => [
            ['location_id' => '2921044', 'name' => 'Germany', 'region_level' => 'COUNTRY', 'region_code' => 'DE'],
            ['location_id' => '2951839', 'name' => 'Bavaria', 'region_level' => 'PROVINCE', 'region_code' => 'DE-BY'],
            ['location_id' => '2867714', 'name' => 'Munich', 'region_level' => 'CITY', 'region_code' => 'DE-BY'],
            ['location_id' => '999', 'name' => 'Some district', 'region_level' => 'DISTRICT', 'region_code' => 'DE'],
        ]]))]);

        $locations = $this->client()->locations();

        $this->assertSame([
            ['2921044', 'Germany', 'country', 'DE'],
            ['2951839', 'Bavaria', 'province', 'DE'],
            ['2867714', 'Munich', 'city', 'DE'],
        ], array_map(static fn ($o) => [$o->id, $o->name, $o->type, $o->countryCode], $locations));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/tool/region/')
            && $request['placements'] === '["PLACEMENT_TIKTOK"]'
            && $request['objective_type'] === 'REACH');
    }

    public function test_languages_use_the_code_as_id(): void
    {
        Http::fake(['business-api.tiktok.com/*' => Http::response(self::ok(['languages' => [['code' => 'de', 'name' => 'German'], ['code' => 'en', 'name' => 'English']]]))]);

        $this->assertSame(['de', 'en'], array_map(static fn ($o) => $o->id, $this->client()->languages()));
    }

    public function test_an_error_envelope_throws_and_is_not_cached(): void
    {
        Http::fake(['business-api.tiktok.com/*' => Http::sequence()
            ->push(['code' => 40001, 'message' => 'Access token is invalid', 'request_id' => 'req-2', 'data' => []])
            ->push(self::ok(['list' => [['code' => 'de', 'name' => 'German']]]))]);

        try {
            $this->client()->languages();
            $this->fail('An error envelope must throw.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('TikTok API error 40001', $e->getMessage());
            $this->assertStringNotContainsString('tt-token', $e->getMessage());
        }

        $this->assertCount(1, $this->client()->languages());
    }

    public function test_audience_size_posts_the_criteria_and_reads_the_range(): void
    {
        Http::fake(['business-api.tiktok.com/*' => Http::response(self::ok(['user_count' => ['lower_end' => 120000, 'upper_end' => 150000]]))]);

        $size = $this->client()->audienceSize([
            'location_ids' => ['2867714'],
            'languages' => ['de'],
            'age_groups' => ['AGE_25_34'],
            'gender' => 'GENDER_UNLIMITED',
            'interest_category_ids' => ['15000000'],
            'actions' => [['scene' => 'CREATOR_RELATED', 'category_ids' => ['201'], 'period_days' => 15, 'user_actions' => ['FOLLOWING']]],
        ]);

        $this->assertSame(['lower' => 120000, 'upper' => 150000], $size);
        Http::assertSent(function (Request $request): bool {
            $actions = $request['actions'];

            return $request->method() === 'POST'
                && str_ends_with($request->url(), '/ad/audience_size/estimate/')
                && $request['advertiser_id'] === '7012345678901234567'
                && $request['location_ids'] === ['2867714']
                && $actions[0]['action_scene'] === 'CREATOR_RELATED'
                && $actions[0]['creator_user_actions'] === ['FOLLOWING']
                && $actions[0]['action_period'] === 15;
        });
    }

    public function test_audience_size_failures_degrade_to_unavailable(): void
    {
        $criteria = ['location_ids' => ['1'], 'languages' => [], 'age_groups' => [], 'gender' => 'GENDER_UNLIMITED', 'interest_category_ids' => [], 'actions' => []];

        Http::fake(['business-api.tiktok.com/*' => Http::sequence()
            ->push('server error', 500)
            ->push(self::ok(['something_else' => 1]))]);

        $this->assertNull($this->client()->audienceSize($criteria));
        $this->assertNull($this->client()->audienceSize($criteria));
        Http::assertSentCount(2);
    }
}
