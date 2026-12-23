<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\ReviewsProvider;
use App\Connectors\Data\PlaceReviews;
use App\Connectors\Data\Review;
use App\Support\ResponseReader;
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

        $place = ResponseReader::of($response->json())->objects('places')[0] ?? null;
        if ($place === null) {
            return null;
        }

        $reviews = [];
        foreach ($place->objects('reviews') as $review) {
            $text = trim($review->object('text')->text('text') ?? $review->object('originalText')->text('text') ?? '');
            if ($text !== '') {
                $reviews[] = new Review($review->int('rating') ?? 0, $text, $review->text('publishTime'));
            }
        }

        return new PlaceReviews(
            placeName: $place->object('displayName')->text('text') ?? $query,
            url: $place->text('googleMapsUri') ?? 'https://maps.google.com/?q='.rawurlencode($query),
            rating: $place->float('rating'),
            totalRatings: $place->int('userRatingCount'),
            reviews: $reviews,
        );
    }
}
