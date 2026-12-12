<?php

declare(strict_types=1);

namespace App\Connectors\Data;

final readonly class PlaceReviews
{
    /**
     * @param  list<Review>  $reviews
     */
    public function __construct(
        public string $placeName,
        public string $url,
        public ?float $rating,
        public ?int $totalRatings,
        public array $reviews,
    ) {}
}
