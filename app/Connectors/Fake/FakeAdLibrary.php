<?php

declare(strict_types=1);

namespace App\Connectors\Fake;

use App\Connectors\Contracts\AdLibrary;
use App\Connectors\Data\LibraryAd;
use App\Fakes\FakeCatalog;

final class FakeAdLibrary implements AdLibrary
{
    public function isFake(): bool
    {
        return true;
    }

    public function search(string $searchTerms, array $countries, int $limit = 10): array
    {
        $templates = [
            ['New this season at %s: see what is new and book your spot today.', 'Book now'],
            ['%s: trusted by customers in your region for years. Get your personal offer.', 'Get offer'],
            ['Only this month: try %s and save on your first order.', 'Learn more'],
        ];

        $ads = [];
        foreach (array_slice($templates, 0, $limit) as $i => [$body, $title]) {
            $id = (string) FakeCatalog::number($searchTerms.$i, 100000000, 999999999);
            $ads[] = new LibraryAd(
                id: $id,
                pageName: $searchTerms,
                body: sprintf($body, $searchTerms),
                title: $title,
                snapshotUrl: 'https://www.facebook.com/ads/library/?id='.$id,
                startedAt: '2026-'.str_pad((string) (9 + $i), 2, '0', STR_PAD_LEFT).'-01',
                platforms: $i === 1 ? ['facebook'] : ['facebook', 'instagram'],
            );
        }

        return $ads;
    }
}
