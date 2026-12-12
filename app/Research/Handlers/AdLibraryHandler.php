<?php

declare(strict_types=1);

namespace App\Research\Handlers;

use App\Connectors\Contracts\AdLibrary;
use App\Enums\SignalKind;
use App\Models\Source;
use App\Research\SignalWriter;
use App\Research\SourceHandler;
use Illuminate\Support\Str;

final class AdLibraryHandler implements SourceHandler
{
    public function __construct(
        private readonly AdLibrary $library,
        private readonly SignalWriter $signals,
    ) {}

    public function usesFake(): bool
    {
        return $this->library->isFake();
    }

    public function handle(Source $source): int
    {
        $project = $source->project;
        $countries = $project->countries() !== []
            ? $project->countries()
            : array_values(array_map(strval(...), (array) config('felt.meta.ad_library_countries')));

        $source->reportProgress(30, 'Searching the Meta Ad Library');
        $ads = $this->library->search((string) $source->target, $countries, 10);

        $count = 0;
        foreach ($ads as $ad) {
            $this->signals->write(
                $source,
                SignalKind::CompetitorAd,
                sprintf('Ad by %s: %s', $ad->pageName !== '' ? $ad->pageName : $source->target, Str::limit($ad->body, 80)),
                $ad->body.($ad->title !== null ? "\nHeadline: ".$ad->title : ''),
                $ad->snapshotUrl,
                0.6,
                ['ad_id' => $ad->id, 'page_name' => $ad->pageName, 'started_at' => $ad->startedAt, 'platforms' => $ad->platforms],
            );
            $count++;
        }

        return $count;
    }
}
