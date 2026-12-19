<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Connectors\Contracts\AdLibrary;
use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Contracts\ReviewsProvider;
use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Live\LinkedInMarketingTargeting;
use App\Connectors\Live\MetaMarketingTargeting;
use App\Connectors\Live\TikTokMarketingTargeting;
use App\Support\RuntimeMode;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ConnectorBindingTest extends TestCase
{
    private function rebind(): void
    {
        foreach ([MetaTargeting::class, AdLibrary::class, KeywordPlanner::class, ReviewsProvider::class, LinkedInTargeting::class, TikTokTargeting::class] as $abstract) {
            $this->app->forgetInstance($abstract);
        }
    }

    public function test_connectors_fall_back_to_fakes_when_keys_are_missing(): void
    {
        config(['felt.fake_connectors' => false, 'felt.meta.access_token' => null, 'felt.google_places.api_key' => null, 'felt.google_ads.developer_token' => null]);
        $this->rebind();

        $this->assertTrue(app(MetaTargeting::class)->isFake());
        $this->assertTrue(app(AdLibrary::class)->isFake());
        $this->assertTrue(app(KeywordPlanner::class)->isFake());
        $this->assertTrue(app(ReviewsProvider::class)->isFake());
        $this->assertTrue(app(RuntimeMode::class)->usesFakes());
    }

    public function test_linkedin_falls_back_to_the_fake_without_credentials_and_is_used_on_demo_installs(): void
    {
        config(['felt.fake_connectors' => false, 'felt.meta.access_token' => null, 'felt.linkedin.access_token' => null, 'felt.linkedin.refresh_token' => null]);
        $this->rebind();

        $this->assertTrue(app(LinkedInTargeting::class)->isFake());
        // Meta is fake as well: a demo install, so the fake LinkedIn catalogue may be used.
        $this->assertTrue(app(RuntimeMode::class)->linkedInUsable());
    }

    public function test_a_live_install_without_linkedin_credentials_does_not_use_the_linkedin_fake(): void
    {
        config([
            'felt.fake_connectors' => false,
            'felt.meta.access_token' => 'token', 'felt.meta.ad_account_id' => 'act_123',
            'felt.linkedin.access_token' => null, 'felt.linkedin.refresh_token' => null,
        ]);
        $this->rebind();

        $mode = app(RuntimeMode::class);
        $this->assertTrue(app(LinkedInTargeting::class)->isFake());
        $this->assertFalse($mode->linkedInUsable());
        $this->assertArrayHasKey('linkedin_targeting', $mode->connectors());
    }

    public function test_forced_fakes_make_linkedin_usable_even_with_live_meta_keys(): void
    {
        config(['felt.fake_connectors' => true, 'felt.meta.access_token' => 'token', 'felt.meta.ad_account_id' => 'act_123']);
        $this->rebind();

        $this->assertTrue(app(LinkedInTargeting::class)->isFake());
        $this->assertTrue(app(RuntimeMode::class)->linkedInUsable());
    }

    public function test_live_linkedin_targeting_is_used_with_an_access_token_or_a_refresh_token(): void
    {
        config(['felt.fake_connectors' => false, 'felt.linkedin.access_token' => 'li-token']);
        $this->rebind();
        $this->assertInstanceOf(LinkedInMarketingTargeting::class, app(LinkedInTargeting::class));
        $this->assertTrue(app(RuntimeMode::class)->linkedInUsable());

        config(['felt.linkedin.access_token' => null, 'felt.linkedin.client_id' => 'id', 'felt.linkedin.client_secret' => 'secret', 'felt.linkedin.refresh_token' => 'refresh']);
        $this->rebind();
        $this->assertInstanceOf(LinkedInMarketingTargeting::class, app(LinkedInTargeting::class));
    }

    public function test_tiktok_uses_its_fake_only_on_demo_installs(): void
    {
        config(['felt.fake_connectors' => false, 'felt.meta.access_token' => null, 'felt.tiktok.access_token' => null]);
        $this->rebind();
        $this->assertTrue(app(TikTokTargeting::class)->isFake());
        $this->assertTrue(app(RuntimeMode::class)->tikTokUsable());

        // Meta live, no TikTok keys: the fake TikTok catalogue must not be used.
        config(['felt.meta.access_token' => 'token', 'felt.meta.ad_account_id' => 'act_123']);
        $this->rebind();
        $mode = app(RuntimeMode::class);
        $this->assertTrue(app(TikTokTargeting::class)->isFake());
        $this->assertFalse($mode->tikTokUsable());
        $this->assertArrayHasKey('tiktok_targeting', $mode->connectors());

        // An access token alone is not enough: TikTok needs the advertiser id too.
        config(['felt.tiktok.access_token' => 'tt-token', 'felt.tiktok.advertiser_id' => null]);
        $this->rebind();
        $this->assertTrue(app(TikTokTargeting::class)->isFake());

        config(['felt.tiktok.advertiser_id' => '7012345678901234567']);
        $this->rebind();
        $this->assertInstanceOf(TikTokMarketingTargeting::class, app(TikTokTargeting::class));
        $this->assertTrue(app(RuntimeMode::class)->tikTokUsable());
    }

    public function test_live_meta_targeting_is_used_when_credentials_exist(): void
    {
        config(['felt.fake_connectors' => false, 'felt.meta.access_token' => 'token', 'felt.meta.ad_account_id' => 'act_123']);
        $this->rebind();

        $this->assertInstanceOf(MetaMarketingTargeting::class, app(MetaTargeting::class));
    }

    public function test_live_targeting_search_maps_the_marketing_api_response(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['data' => [
                ['id' => '6003107902433', 'name' => 'Wine', 'type' => 'interests', 'path' => ['Interests', 'Food and drink', 'Wine'], 'audience_size_lower_bound' => 1000, 'audience_size_upper_bound' => 1200],
                ['id' => '1', 'name' => 'Some behavior', 'type' => 'behaviors'],
            ]]),
        ]);

        $connector = new MetaMarketingTargeting(app(HttpFactory::class), 'token', '123', 'v27.0');
        $options = $connector->search('wine', 'interests');

        $this->assertCount(1, $options);
        $this->assertSame('6003107902433', $options[0]->id);
        $this->assertSame(['Interests', 'Food and drink', 'Wine'], $options[0]->path);
        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://graph.facebook.com/v27.0/act_123/targetingsearch')
            && $r['limit_type'] === 'interests'
            && $r->hasHeader('Authorization', 'Bearer token')
            && ! str_contains($r->url(), 'access_token'));
    }

    public function test_reach_estimate_failures_degrade_to_unavailable(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'nope']], 400)]);

        $connector = new MetaMarketingTargeting(app(HttpFactory::class), 'token', '123', 'v27.0');

        $this->assertNull($connector->reachEstimate(['geo_locations' => ['countries' => ['DE']]]));
    }
}
