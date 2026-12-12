<?php

declare(strict_types=1);

namespace App\Research\Handlers;

use App\Connectors\Contracts\ReviewsProvider;
use App\Enums\SignalKind;
use App\Models\Source;
use App\Research\SignalWriter;
use App\Research\SourceHandler;
use App\Support\Region;
use Illuminate\Support\Str;

/**
 * Public Google reviews of the client or a competitor. Author names are not stored.
 */
final class GoogleReviewsHandler implements SourceHandler
{
    public function __construct(
        private readonly ReviewsProvider $reviews,
        private readonly SignalWriter $signals,
    ) {}

    public function usesFake(): bool
    {
        return $this->reviews->isFake();
    }

    public function handle(Source $source): int
    {
        $project = $source->project;
        $region = $project->regionList()[0] ?? null;
        $query = trim($source->target.' '.($region instanceof Region && $region->type !== 'country' ? $region->label : ''));

        $source->reportProgress(30, 'Looking up the place');
        $place = $this->reviews->reviews($query, $project->language, $region?->country);
        if ($place === null) {
            $source->reportProgress(90, 'No matching place found');

            return 0;
        }

        $count = 0;
        foreach ($place->reviews as $review) {
            // Strong opinions (1–2 or 5 stars) carry more signal than neutral ones.
            $weight = in_array($review->rating, [1, 2, 5], true) ? 0.7 : 0.5;
            $this->signals->write(
                $source,
                SignalKind::Review,
                sprintf('%d★ review of %s: %s', $review->rating, $place->placeName, Str::limit($review->text, 80)),
                $review->text,
                $place->url,
                $weight,
                [
                    'rating' => $review->rating,
                    'place' => $place->placeName,
                    'place_rating' => $place->rating,
                    'place_total_ratings' => $place->totalRatings,
                    'published_at' => $review->publishedAt,
                    'subject' => $source->target === $project->client_name ? 'client' : 'competitor',
                ],
            );
            $count++;
        }

        return $count;
    }
}
