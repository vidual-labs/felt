<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\AdLibrary;
use App\Connectors\Data\LibraryAd;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Meta Ad Library API (ads_archive). Non-political ads are only returned for EU delivery.
 */
final class MetaAdLibrary implements AdLibrary
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $accessToken,
        private readonly string $graphVersion,
    ) {}

    public function isFake(): bool
    {
        return false;
    }

    public function search(string $searchTerms, array $countries, int $limit = 10): array
    {
        // Token in the Authorization header, never in the URL: URLs end up in exception messages and logs.
        $response = $this->http->timeout(30)
            ->withToken($this->accessToken)
            ->get("https://graph.facebook.com/{$this->graphVersion}/ads_archive", [
                'search_terms' => $searchTerms,
                'ad_reached_countries' => json_encode(array_values($countries)),
                'ad_active_status' => 'ALL',
                'ad_type' => 'ALL',
                'fields' => 'id,page_name,ad_creative_bodies,ad_creative_link_titles,ad_snapshot_url,ad_delivery_start_time,publisher_platforms',
                'limit' => $limit,
            ])
            ->throw();

        $ads = [];
        foreach ((array) $response->json('data', []) as $row) {
            $body = trim((string) (($row['ad_creative_bodies'] ?? [])[0] ?? ''));
            if ($body === '' || ! isset($row['id'])) {
                continue;
            }
            $ads[] = new LibraryAd(
                id: (string) $row['id'],
                pageName: (string) ($row['page_name'] ?? ''),
                body: $body,
                title: isset($row['ad_creative_link_titles'][0]) ? (string) $row['ad_creative_link_titles'][0] : null,
                // ad_snapshot_url carries an access_token; link to the public Ad Library page instead.
                snapshotUrl: 'https://www.facebook.com/ads/library/?id='.rawurlencode((string) $row['id']),
                startedAt: isset($row['ad_delivery_start_time']) ? (string) $row['ad_delivery_start_time'] : null,
                platforms: array_values(array_map('strval', (array) ($row['publisher_platforms'] ?? []))),
            );
        }

        return $ads;
    }
}
