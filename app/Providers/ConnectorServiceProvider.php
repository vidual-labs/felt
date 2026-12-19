<?php

declare(strict_types=1);

namespace App\Providers;

use App\Connectors\Contracts\AdLibrary;
use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Contracts\ReviewsProvider;
use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Contracts\WebsiteCrawler;
use App\Connectors\Fake\FakeAdLibrary;
use App\Connectors\Fake\FakeKeywordPlanner;
use App\Connectors\Fake\FakeLinkedInTargeting;
use App\Connectors\Fake\FakeMetaTargeting;
use App\Connectors\Fake\FakeReviewsProvider;
use App\Connectors\Fake\FakeTikTokTargeting;
use App\Connectors\Fake\FakeWebsiteCrawler;
use App\Connectors\Live\GoogleAdsKeywordPlanner;
use App\Connectors\Live\GooglePlacesReviewsProvider;
use App\Connectors\Live\HttpWebsiteCrawler;
use App\Connectors\Live\LinkedInMarketingTargeting;
use App\Connectors\Live\MetaAdLibrary;
use App\Connectors\Live\MetaMarketingTargeting;
use App\Connectors\Live\TikTokMarketingTargeting;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Binds each connector to its live implementation when credentials exist, otherwise to its fake.
 */
final class ConnectorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WebsiteCrawler::class, function (Application $app): WebsiteCrawler {
            if ($this->forceFakes($app)) {
                return new FakeWebsiteCrawler;
            }

            return new HttpWebsiteCrawler(
                $app->make(HttpFactory::class),
                (int) config('felt.crawler.timeout'),
                (string) config('felt.crawler.user_agent'),
            );
        });

        $this->app->singleton(ReviewsProvider::class, function (Application $app): ReviewsProvider {
            $key = config('felt.google_places.api_key');

            return $this->forceFakes($app) || empty($key)
                ? new FakeReviewsProvider
                : new GooglePlacesReviewsProvider($app->make(HttpFactory::class), (string) $key);
        });

        $this->app->singleton(AdLibrary::class, function (Application $app): AdLibrary {
            $meta = (array) config('felt.meta');

            return $this->forceFakes($app) || empty($meta['access_token'])
                ? new FakeAdLibrary
                : new MetaAdLibrary($app->make(HttpFactory::class), (string) $meta['access_token'], (string) $meta['graph_version']);
        });

        $this->app->singleton(MetaTargeting::class, function (Application $app): MetaTargeting {
            $meta = (array) config('felt.meta');

            return $this->forceFakes($app) || empty($meta['access_token']) || empty($meta['ad_account_id'])
                ? new FakeMetaTargeting
                : new MetaMarketingTargeting(
                    $app->make(HttpFactory::class),
                    (string) $meta['access_token'],
                    (string) preg_replace('/^act_/', '', (string) $meta['ad_account_id']),
                    (string) $meta['graph_version'],
                );
        });

        $this->app->singleton(LinkedInTargeting::class, function (Application $app): LinkedInTargeting {
            $l = (array) config('felt.linkedin');
            $refresh = ! empty($l['client_id']) && ! empty($l['client_secret']) && ! empty($l['refresh_token']);

            if ($this->forceFakes($app) || (empty($l['access_token']) && ! $refresh)) {
                return new FakeLinkedInTargeting;
            }

            return new LinkedInMarketingTargeting(
                http: $app->make(HttpFactory::class),
                cache: $app->make('cache.store'),
                apiVersion: (string) $l['api_version'],
                accessToken: empty($l['access_token']) ? null : (string) $l['access_token'],
                clientId: $refresh ? (string) $l['client_id'] : null,
                clientSecret: $refresh ? (string) $l['client_secret'] : null,
                refreshToken: $refresh ? (string) $l['refresh_token'] : null,
            );
        });

        $this->app->singleton(TikTokTargeting::class, function (Application $app): TikTokTargeting {
            $t = (array) config('felt.tiktok');

            return $this->forceFakes($app) || empty($t['access_token']) || empty($t['advertiser_id'])
                ? new FakeTikTokTargeting
                : new TikTokMarketingTargeting(
                    http: $app->make(HttpFactory::class),
                    cache: $app->make('cache.store'),
                    accessToken: (string) $t['access_token'],
                    advertiserId: preg_replace('/\D/', '', (string) $t['advertiser_id']) ?? '',
                );
        });

        $this->app->singleton(KeywordPlanner::class, function (Application $app): KeywordPlanner {
            $g = (array) config('felt.google_ads');
            $complete = ! empty($g['developer_token']) && ! empty($g['client_id']) && ! empty($g['client_secret'])
                && ! empty($g['refresh_token']) && ! empty($g['customer_id']);

            if ($this->forceFakes($app) || ! $complete) {
                return new FakeKeywordPlanner;
            }

            return new GoogleAdsKeywordPlanner(
                http: $app->make(HttpFactory::class),
                cache: $app->make('cache.store'),
                developerToken: (string) $g['developer_token'],
                clientId: (string) $g['client_id'],
                clientSecret: (string) $g['client_secret'],
                refreshToken: (string) $g['refresh_token'],
                customerId: preg_replace('/\D/', '', (string) $g['customer_id']) ?? '',
                loginCustomerId: empty($g['login_customer_id']) ? null : (preg_replace('/\D/', '', (string) $g['login_customer_id']) ?? null),
                apiVersion: (string) $g['api_version'],
                currency: (string) $g['currency'],
            );
        });
    }

    private function forceFakes(Application $app): bool
    {
        return (bool) config('felt.fake_connectors');
    }
}
