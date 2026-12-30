<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Data\ReachEstimate;
use App\Connectors\Data\TargetingOption;
use App\Support\ResponseReader;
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
        $rows = $this->get("act_{$this->adAccountId}/targetingsearch", [
            'q' => $query,
            'limit_type' => $type,
            'limit' => $limit,
        ]);

        $options = [];
        foreach ($rows as $row) {
            $id = $row->text('id');
            $name = $row->text('name');
            if ($id === null || $name === null || ($row->text('type') ?? $type) !== $type) {
                continue;
            }
            $options[] = new TargetingOption(
                id: $id,
                name: $name,
                type: $type,
                path: $row->texts('path'),
                audienceLower: $row->int('audience_size_lower_bound'),
                audienceUpper: $row->int('audience_size_upper_bound'),
            );
        }

        return $options;
    }

    public function locales(string $languageName): array
    {
        $locales = [];
        foreach ($this->get('search', ['type' => 'adlocale', 'q' => $languageName, 'limit' => 5]) as $row) {
            $key = $row->int('key');
            $name = $row->text('name');
            if ($key !== null && $name !== null) {
                $locales[] = ['key' => $key, 'name' => $name];
            }
        }

        return $locales;
    }

    public function reachEstimate(array $targetingSpec): ?ReachEstimate
    {
        try {
            $rows = $this->get("act_{$this->adAccountId}/delivery_estimate", [
                'optimization_goal' => 'REACH',
                'targeting_spec' => json_encode($targetingSpec),
            ]);
        } catch (RequestException) {
            return null;
        }

        $lower = ($rows[0] ?? null)?->int('estimate_mau_lower_bound');
        $upper = ($rows[0] ?? null)?->int('estimate_mau_upper_bound');

        return $lower !== null && $upper !== null ? new ReachEstimate($lower, $upper) : null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<ResponseReader> the rows under "data"
     */
    private function get(string $path, array $query): array
    {
        // Token in the Authorization header, never in the URL: URLs end up in exception messages and logs.
        $response = $this->http->timeout(30)
            ->withToken($this->accessToken)
            ->get("https://graph.facebook.com/{$this->graphVersion}/{$path}", $query)
            ->throw();

        return ResponseReader::of($response->json())->objects('data');
    }
}
