<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Data\ReachEstimate;
use App\Connectors\Data\TargetingOption;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;

/**
 * Meta Marketing API: targeting search, locale search and delivery estimate.
 */
final class MetaMarketingTargeting implements MetaTargeting
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $accessToken,
        private readonly string $adAccountId,
        private readonly string $graphVersion,
    ) {}

    public function isFake(): bool
    {
        return false;
    }

    public function search(string $query, string $type, int $limit = 10): array
    {
        $response = $this->get("act_{$this->adAccountId}/targetingsearch", [
            'q' => $query,
            'limit_type' => $type,
            'limit' => $limit,
        ]);

        $options = [];
        foreach ((array) $response['data'] as $row) {
            if (($row['type'] ?? $type) !== $type) {
                continue;
            }
            $options[] = new TargetingOption(
                id: (string) $row['id'],
                name: (string) $row['name'],
                type: $type,
                path: array_values(array_map('strval', (array) ($row['path'] ?? []))),
                audienceLower: isset($row['audience_size_lower_bound']) ? (int) $row['audience_size_lower_bound'] : null,
                audienceUpper: isset($row['audience_size_upper_bound']) ? (int) $row['audience_size_upper_bound'] : null,
            );
        }

        return $options;
    }

    public function locales(string $languageName): array
    {
        $response = $this->get('search', ['type' => 'adlocale', 'q' => $languageName, 'limit' => 5]);

        $locales = [];
        foreach ((array) $response['data'] as $row) {
            $locales[] = ['key' => (int) $row['key'], 'name' => (string) $row['name']];
        }

        return $locales;
    }

    public function reachEstimate(array $targetingSpec): ?ReachEstimate
    {
        try {
            $response = $this->get("act_{$this->adAccountId}/delivery_estimate", [
                'optimization_goal' => 'REACH',
                'targeting_spec' => json_encode($targetingSpec),
            ]);
        } catch (RequestException) {
            return null;
        }

        $row = $response['data'][0] ?? null;
        if (! is_array($row) || ! isset($row['estimate_mau_lower_bound'], $row['estimate_mau_upper_bound'])) {
            return null;
        }

        return new ReachEstimate((int) $row['estimate_mau_lower_bound'], (int) $row['estimate_mau_upper_bound']);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{data: array<int, array<string, mixed>>}
     */
    private function get(string $path, array $query): array
    {
        // Token in the Authorization header, never in the URL: URLs end up in exception messages and logs.
        $response = $this->http->timeout(30)
            ->withToken($this->accessToken)
            ->get("https://graph.facebook.com/{$this->graphVersion}/{$path}", $query)
            ->throw();

        $data = $response->json('data');

        return ['data' => is_array($data) ? array_values($data) : []];
    }
}
