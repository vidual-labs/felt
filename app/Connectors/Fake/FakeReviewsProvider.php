<?php

declare(strict_types=1);

namespace App\Connectors\Fake;

use App\Connectors\Contracts\ReviewsProvider;
use App\Connectors\Data\PlaceReviews;
use App\Connectors\Data\Review;
use App\Fakes\FakeCatalog;

final class FakeReviewsProvider implements ReviewsProvider
{
    public function isFake(): bool
    {
        return true;
    }

    public function reviews(string $query, string $language, ?string $regionCode = null): PlaceReviews
    {
        // The fake infers the business type from the place name (e.g. "Weinbar ...").
        $data = FakeCatalog::topic(FakeCatalog::detectTopic($query));
        $reviews = [];

        foreach ($data['review_positive'] as $i => $positive) {
            $reviews[] = new Review(FakeCatalog::number($query.$i, 4, 5), ucfirst($positive).'. Would recommend.', '2026-'.str_pad((string) (10 - $i), 2, '0', STR_PAD_LEFT).'-15T18:00:00Z');
        }
        foreach ($data['review_negative'] as $i => $negative) {
            $reviews[] = new Review(FakeCatalog::number($query.'n'.$i, 2, 3), 'Good overall, but '.$negative.'.', '2026-0'.($i + 3).'-02T12:00:00Z');
        }

        return new PlaceReviews(
            placeName: $query,
            url: 'https://maps.google.com/?q='.rawurlencode($query),
            rating: FakeCatalog::number($query, 38, 48) / 10,
            totalRatings: FakeCatalog::number($query, 40, 900),
            reviews: $reviews,
        );
    }
}
