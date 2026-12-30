<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Data\KeywordIdea;
use App\Support\ResponseReader;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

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

        return array_map(fn (ResponseReader $row): KeywordIdea => $this->toIdea($row, 'keywordIdeaMetrics'), $results);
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
            $idea = $this->toIdea($row, 'keywordMetrics');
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

    private function toIdea(ResponseReader $row, string $metricsKey): KeywordIdea
    {
        $metrics = $row->object($metricsKey);
        $competition = $metrics->text('competition');
        $cpcLow = $metrics->int('lowTopOfPageBidMicros');
        $cpcHigh = $metrics->int('highTopOfPageBidMicros');

        return new KeywordIdea(
            text: $row->text('text') ?? '',
            avgMonthlySearches: $metrics->int('avgMonthlySearches') ?? 0,
            competition: in_array($competition, ['LOW', 'MEDIUM', 'HIGH'], true) ? $competition : 'UNSPECIFIED',
            cpcLow: $cpcLow !== null ? round($cpcLow / 1_000_000, 2) : null,
            cpcHigh: $cpcHigh !== null ? round($cpcHigh / 1_000_000, 2) : null,
        );
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<ResponseReader>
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
            ->post("https://googleads.googleapis.com/{$this->apiVersion}/customers/{$this->customerId}:{$method}", $body);

        if ($response->status() === 401) {
            $this->cache->forget(self::TOKEN_CACHE_KEY); // revoked or expired early: fetch a new one next time
        }
        $response->throw();

        // Rows without keyword text are of no use and would break the mapping.
        return array_values(array_filter(
            ResponseReader::of($response->json())->objects('results'),
            static fn (ResponseReader $row): bool => $row->text('text') !== null,
        ));
    }

    private const TOKEN_CACHE_KEY = 'felt:google-ads:access-token';

    private function accessToken(): string
    {
        $cached = $this->cache->get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->http->asForm()->timeout(20)
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'refresh_token',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'refresh_token' => $this->refreshToken,
            ])
            ->throw();

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Google OAuth answered without an access token.');
        }

        // Cache a little shorter than Google's lifetime so a token never expires mid-request.
        $ttl = max(60, (ResponseReader::of($response->json())->int('expires_in') ?? 3600) - 300);
        $this->cache->put(self::TOKEN_CACHE_KEY, $token, $ttl);

        return $token;
    }
}
