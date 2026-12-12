<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Live\GooglePlacesReviewsProvider;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GooglePlacesReviewsProviderTest extends TestCase
{
    private const ENDPOINT = 'https://places.googleapis.com/v1/places:searchText';

    private function provider(): GooglePlacesReviewsProvider
    {
        return new GooglePlacesReviewsProvider($this->app->make(HttpFactory::class), 'places-key');
    }

    public function test_it_sends_a_text_search_with_the_key_and_field_mask_in_headers(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['places' => []])]);

        $this->provider()->reviews('Weinbar Zum Korken Wien', 'de', 'AT');

        Http::assertSent(fn (Request $r): bool => $r->url() === self::ENDPOINT
            && $r->method() === 'POST'
            && $r->hasHeader('X-Goog-Api-Key', 'places-key')
            && $r->hasHeader('X-Goog-FieldMask', 'places.displayName,places.rating,places.userRatingCount,places.googleMapsUri,places.reviews')
            && $r->data() === ['textQuery' => 'Weinbar Zum Korken Wien', 'languageCode' => 'de', 'regionCode' => 'AT', 'pageSize' => 1]
            && ! str_contains($r->url(), 'key=')
            && ! str_contains($r->url(), 'places-key'));
    }

    public function test_region_code_is_left_out_when_not_given(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['places' => []])]);

        $this->provider()->reviews('Weinbar', 'de');

        Http::assertSent(fn (Request $r): bool => $r->data() === ['textQuery' => 'Weinbar', 'languageCode' => 'de', 'pageSize' => 1]);
    }

    public function test_the_first_place_is_mapped_to_place_reviews(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['places' => [[
            'displayName' => ['text' => 'Zum Korken', 'languageCode' => 'de'],
            'rating' => 4.6,
            'userRatingCount' => 312,
            'googleMapsUri' => 'https://maps.google.com/?cid=1234567890',
            'reviews' => [
                [
                    'name' => 'places/abc/reviews/1',
                    'rating' => 5,
                    'text' => ['text' => '  Tolle Naturweine und sehr gute Beratung.  ', 'languageCode' => 'de'],
                    'originalText' => ['text' => 'Tolle Naturweine und sehr gute Beratung.', 'languageCode' => 'de'],
                    'authorAttribution' => ['displayName' => 'Max Mustermann'],
                    'publishTime' => '2026-10-03T18:22:11Z',
                ],
                [
                    'rating' => 3,
                    'originalText' => ['text' => 'Nice wine, a bit loud.', 'languageCode' => 'en'],
                ],
                ['rating' => 1, 'text' => ['text' => '   ']],
                ['rating' => 4],
            ],
        ], [
            'displayName' => ['text' => 'Second result, ignored'],
        ]]])]);

        $place = $this->provider()->reviews('Zum Korken Wien', 'de', 'AT');

        $this->assertNotNull($place);
        $this->assertSame('Zum Korken', $place->placeName);
        $this->assertSame('https://maps.google.com/?cid=1234567890', $place->url);
        $this->assertSame(4.6, $place->rating);
        $this->assertSame(312, $place->totalRatings);

        // Reviews without text are skipped; author names are never kept.
        $this->assertCount(2, $place->reviews);
        $this->assertSame(5, $place->reviews[0]->rating);
        $this->assertSame('Tolle Naturweine und sehr gute Beratung.', $place->reviews[0]->text);
        $this->assertSame('2026-10-03T18:22:11Z', $place->reviews[0]->publishedAt);
        $this->assertSame(3, $place->reviews[1]->rating);
        $this->assertSame('Nice wine, a bit loud.', $place->reviews[1]->text);
        $this->assertNull($place->reviews[1]->publishedAt);
    }

    public function test_missing_place_fields_fall_back_to_the_query(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['places' => [['id' => 'abc']]])]);

        $place = $this->provider()->reviews('Zum Korken Wien', 'de');

        $this->assertNotNull($place);
        $this->assertSame('Zum Korken Wien', $place->placeName);
        $this->assertSame('https://maps.google.com/?q=Zum%20Korken%20Wien', $place->url);
        $this->assertNull($place->rating);
        $this->assertNull($place->totalRatings);
        $this->assertSame([], $place->reviews);
    }

    public function test_no_match_returns_null(): void
    {
        // The Places API answers an unmatched text search with an empty object.
        Http::fake([self::ENDPOINT => Http::response([])]);

        $this->assertNull($this->provider()->reviews('Does not exist anywhere', 'de'));
    }

    public function test_an_api_error_throws_a_request_exception(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['error' => ['code' => 403, 'message' => 'API key not valid.', 'status' => 'PERMISSION_DENIED']], 403)]);

        try {
            $this->provider()->reviews('Zum Korken', 'de');
            $this->fail('Expected RequestException.');
        } catch (RequestException $e) {
            $this->assertSame(403, $e->response->status());
            $this->assertStringNotContainsString('places-key', $e->getMessage());
        }
    }
}
