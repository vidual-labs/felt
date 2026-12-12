<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Live\MetaAdLibrary;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MetaAdLibraryTest extends TestCase
{
    private function library(): MetaAdLibrary
    {
        return new MetaAdLibrary($this->app->make(HttpFactory::class), 'meta-token', 'v27.0');
    }

    public function test_it_queries_ads_archive_with_the_token_in_the_authorization_header(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => []])]);

        $this->library()->search('naturwein', ['DE', 'AT'], 5);

        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://graph.facebook.com/v27.0/ads_archive?')
            && $r->method() === 'GET'
            && $r->hasHeader('Authorization', 'Bearer meta-token')
            && ! str_contains($r->url(), 'access_token')
            && ! str_contains($r->url(), 'meta-token')
            && $r['search_terms'] === 'naturwein'
            && $r['ad_reached_countries'] === '["DE","AT"]'
            && $r['ad_active_status'] === 'ALL'
            && $r['ad_type'] === 'ALL'
            && $r['fields'] === 'id,page_name,ad_creative_bodies,ad_creative_link_titles,ad_snapshot_url,ad_delivery_start_time,publisher_platforms'
            && (int) $r['limit'] === 5);
    }

    public function test_the_response_is_mapped_to_library_ads(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [
            [
                'id' => '1234567890123456',
                'page_name' => 'Weinhandlung Korken',
                'ad_creative_bodies' => ['  Naturweine direkt vom Winzer. Jetzt probieren!  ', 'Second variant'],
                'ad_creative_link_titles' => ['Probierpaket bestellen'],
                'ad_snapshot_url' => 'https://www.facebook.com/ads/archive/render_ad/?id=1234567890123456&access_token=SECRET',
                'ad_delivery_start_time' => '2026-09-01',
                'publisher_platforms' => ['facebook', 'instagram'],
            ],
            [
                'id' => '222',
                'page_name' => 'Image only',
                'ad_creative_bodies' => [],
            ],
            [
                'id' => '333',
                'ad_creative_bodies' => ['Minimal ad'],
            ],
        ], 'paging' => ['cursors' => ['after' => 'abc']]])]);

        $ads = $this->library()->search('naturwein', ['DE']);

        // Ads without body text are skipped.
        $this->assertCount(2, $ads);

        $this->assertSame('1234567890123456', $ads[0]->id);
        $this->assertSame('Weinhandlung Korken', $ads[0]->pageName);
        $this->assertSame('Naturweine direkt vom Winzer. Jetzt probieren!', $ads[0]->body);
        $this->assertSame('Probierpaket bestellen', $ads[0]->title);
        $this->assertSame('2026-09-01', $ads[0]->startedAt);
        $this->assertSame(['facebook', 'instagram'], $ads[0]->platforms);
        // The snapshot URL from the API carries an access token; the public Ad Library page is linked instead.
        $this->assertSame('https://www.facebook.com/ads/library/?id=1234567890123456', $ads[0]->snapshotUrl);
        $this->assertStringNotContainsString('access_token', $ads[0]->snapshotUrl);

        $this->assertSame('333', $ads[1]->id);
        $this->assertSame('', $ads[1]->pageName);
        $this->assertSame('Minimal ad', $ads[1]->body);
        $this->assertNull($ads[1]->title);
        $this->assertNull($ads[1]->startedAt);
        $this->assertSame([], $ads[1]->platforms);
    }

    public function test_an_api_error_throws_a_request_exception_without_leaking_the_token(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => [
            'message' => 'Application does not have permission for this action',
            'type' => 'OAuthException',
            'code' => 10,
        ]], 400)]);

        try {
            $this->library()->search('naturwein', ['DE']);
            $this->fail('Expected RequestException.');
        } catch (RequestException $e) {
            $this->assertSame(400, $e->response->status());
            $this->assertStringNotContainsString('meta-token', $e->getMessage());
        }
    }
}
