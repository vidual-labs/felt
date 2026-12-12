<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

use App\Connectors\Data\PlaceReviews;

interface ReviewsProvider extends Connector
{
    /**
     * Find a place by text query (business name and city) and return its public reviews.
     * Returns null if no place matches.
     */
    public function reviews(string $query, string $language, ?string $regionCode = null): ?PlaceReviews;
}
