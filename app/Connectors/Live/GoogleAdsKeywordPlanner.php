<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Data\KeywordIdea;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Google Ads API (REST): KeywordPlanIdeaService.
 */
final class GoogleAdsKeywordPlanner implements KeywordPlanner
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
        private readonly string $developerToken,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
        private readonly string $customerId,
        private readonly ?string $loginCustomerId,
        private readonly string $apiVersion,
        private readonly string $currency = 'EUR',
    ) {}

    public function isFake(): bool
    {
        return false;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function ideas(array $seeds, ?string $url, array $geoTargetIds, int $languageId, int $limit = 30): array
    {
        $body = $this->baseBody($geoTargetIds, $languageId) + ['pageSize' => $limit];
        $seeds = array_values(array_slice($seeds, 0, 20));

        if ($seeds !== [] && $url !== null) {
            $body['keywordAndUrlSeed'] = ['url' => $url, 'keywords' => $seeds];
        } elseif ($seeds !== []) {
            $body['keywordSeed'] = ['keywords' => $seeds];
        } elseif ($url !== null) {
            $body['urlSeed'] = ['url' => $url];
        } else {
            return [];
        }

        $results = $this->post('generateKeywordIdeas', $body);

        return array_values(array_map(
            fn (array $row): KeywordIdea => $this->toIdea((string) $row['text'], (array) ($row['keywordIdeaMetrics'] ?? [])),
            $results,
        ));
    }

    public function metrics(array $keywords, array $geoTargetIds, int $languageId): array
    {
        if ($keywords === []) {
            return [];
        }

        $results = $this->post('generateKeywordHistoricalMetrics', $this->baseBody($geoTargetIds, $languageId) + [
            'keywords' => array_values(array_slice($keywords, 0, 1000)),
        ]);

        $metrics = [];
        foreach ($results as $row) {
            $idea = $this->toIdea((string) $row['text'], (array) ($row['keywordMetrics'] ?? []));
            $metrics[mb_strtolower($idea->text)] = $idea;
        }

        return $metrics;
    }

    /**
     * @param  list<int>  $geoTargetIds
     * @return array<string, mixed>
     */
    private function baseBody(array $geoTargetIds, int $languageId): array
    {
        return [
            'language' => 'languageConstants/'.$languageId,
            'geoTargetConstants' => array_map(static fn (int $id): string => 'geoTargetConstants/'.$id, $geoTargetIds),
            'keywordPlanNetwork' => 'GOOGLE_SEARCH',
        ];
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    private function toIdea(string $text, array $metrics): KeywordIdea
    {
        $competition = (string) ($metrics['competition'] ?? 'UNSPECIFIED');

        return new KeywordIdea(
            text: $text,
            avgMonthlySearches: (int) ($metrics['avgMonthlySearches'] ?? 0),
            competition: in_array($competition, ['LOW', 'MEDIUM', 'HIGH'], true) ? $competition : 'UNSPECIFIED',
            cpcLow: isset($metrics['lowTopOfPageBidMicros']) ? round(((int) $metrics['lowTopOfPageBidMicros']) / 1_000_000, 2) : null,
            cpcHigh: isset($metrics['highTopOfPageBidMicros']) ? round(((int) $metrics['highTopOfPageBidMicros']) / 1_000_000, 2) : null,
        );
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function post(string $method, array $body): array
    {
        $headers = ['developer-token' => $this->developerToken];
        if ($this->loginCustomerId !== null && $this->loginCustomerId !== '') {
            $headers['login-customer-id'] = $this->loginCustomerId;
        }

        $response = $this->http->timeout(60)
            ->withToken($this->accessToken())
            ->withHeaders($headers)
            ->post("https://googleads.googleapis.com/{$this->apiVersion}/customers/{$this->customerId}:{$method}", $body)
            ->throw();

        /** @var list<array<string, mixed>> $results */
        $results = array_values((array) $response->json('results', []));

        return $results;
    }

    private function accessToken(): string
    {
        return (string) $this->cache->remember('felt:google-ads:access-token', 3000, function (): string {
            return (string) $this->http->asForm()->timeout(20)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'refresh_token',
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'refresh_token' => $this->refreshToken,
                ])
                ->throw()
                ->json('access_token');
        });
    }
}
