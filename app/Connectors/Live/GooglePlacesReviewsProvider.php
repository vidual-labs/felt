<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\ReviewsProvider;
use App\Connectors\Data\PlaceReviews;
use App\Connectors\Data\Review;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Google Places API (New): text search with reviews in the field mask.
 */
final class GooglePlacesReviewsProvider implements ReviewsProvider
{
    private const ENDPOINT = 'https://places.googleapis.com/v1/places:searchText';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $apiKey,
    ) {}

    public function isFake(): bool
    {
        return false;
    }

    public function reviews(string $query, string $language, ?string $regionCode = null): ?PlaceReviews
    {
        $response = $this->http
            ->withHeaders([
                'X-Goog-Api-Key' => $this->apiKey,
                'X-Goog-FieldMask' => 'places.displayName,places.rating,places.userRatingCount,places.googleMapsUri,places.reviews',
            ])
            ->timeout(20)
            ->post(self::ENDPOINT, array_filter([
                'textQuery' => $query,
                'languageCode' => $language,
                'regionCode' => $regionCode,
                'pageSize' => 1,
            ]))
            ->throw();

        $place = $response->json('places.0');
        if (! is_array($place)) {
            return null;
        }

        $reviews = [];
        foreach ((array) ($place['reviews'] ?? []) as $review) {
            $text = $review['text']['text'] ?? $review['originalText']['text'] ?? '';
            if (is_string($text) && trim($text) !== '') {
                $reviews[] = new Review((int) ($review['rating'] ?? 0), trim($text), isset($review['publishTime']) && is_string($review['publishTime']) ? $review['publishTime'] : null);
            }
        }

        return new PlaceReviews(
            placeName: (string) ($place['displayName']['text'] ?? $query),
            url: (string) ($place['googleMapsUri'] ?? 'https://maps.google.com/?q='.rawurlencode($query)),
            rating: isset($place['rating']) ? (float) $place['rating'] : null,
            totalRatings: isset($place['userRatingCount']) ? (int) $place['userRatingCount'] : null,
            reviews: $reviews,
        );
    }
}
