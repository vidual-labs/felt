<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Data\LinkedInEntity;
use App\Support\ResponseReader;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * LinkedIn Marketing API (versioned REST): ad targeting entities and audience counts.
 *
 * Needs an app with access to the Advertising API and a token with the r_ads scope. Either a fixed access
 * token, or client id, client secret and refresh token (the access token is then fetched and cached).
 */
final class LinkedInMarketingTargeting implements LinkedInTargeting
{
    private const BASE = 'https://api.linkedin.com/rest';

    private const TOKEN_CACHE_KEY = 'felt:linkedin:access-token';

    /** @var array<string, list<LinkedInEntity>> */
    private array $listed = [];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
        private readonly string $apiVersion,
        private readonly ?string $accessToken = null,
        private readonly ?string $clientId = null,
        private readonly ?string $clientSecret = null,
        private readonly ?string $refreshToken = null,
    ) {}

    public function isFake(): bool
    {
        return false;
    }

    public function search(string $facet, string $query, int $limit = 10): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $elements = $this->get('/adTargetingEntities?'.http_build_query([
            'q' => 'typeahead',
            'facet' => self::facetUrn($facet),
            'query' => $query,
            'queryVersion' => 'QUERY_USES_URNS',
        ], '', '&', PHP_QUERY_RFC3986));

        return array_slice($this->entitiesFrom($elements, $facet), 0, $limit);
    }

    public function entities(string $facet): array
    {
        return $this->listed[$facet] ??= $this->entitiesFrom($this->get('/adTargetingEntities?'.http_build_query([
            'q' => 'adTargetingFacet',
            'facet' => self::facetUrn($facet),
            'queryVersion' => 'QUERY_USES_URNS',
        ], '', '&', PHP_QUERY_RFC3986)), $facet);
    }

    public function audienceCount(array $criteria): ?int
    {
        try {
            $elements = $this->get('/audienceCounts?q=targetingCriteriaV2&targetingCriteria='.self::restliCriteria($criteria));
        } catch (RequestException) {
            return null;
        }

        $total = $elements[0]['total'] ?? null;

        return is_numeric($total) ? (int) $total : null;
    }

    /**
     * Rest.li 2.0 encoding of the criteria: the structure stays literal, every URN is percent-encoded.
     *
     * (include:(and:List((or:(urn%3Ali%3AadTargetingFacet%3Alocations:List(urn%3Ali%3Ageo%3A1))))),exclude:(or:(…)))
     *
     * @param  array{include: list<array<string, list<string>>>, exclude: array<string, list<string>>}  $criteria
     */
    public static function restliCriteria(array $criteria): string
    {
        $facetList = static fn (string $facet, array $urns): string => rawurlencode(self::facetUrn($facet))
            .':List('.implode(',', array_map(static fn (string $urn): string => rawurlencode($urn), $urns)).')';

        $groups = [];
        foreach ($criteria['include'] as $group) {
            $lists = [];
            foreach ($group as $facet => $urns) {
                if ($urns !== []) {
                    $lists[] = $facetList($facet, $urns);
                }
            }
            if ($lists !== []) {
                $groups[] = '(or:('.implode(',', $lists).'))';
            }
        }
        $encoded = '(include:(and:List('.implode(',', $groups).'))';

        $excluded = [];
        foreach ($criteria['exclude'] as $facet => $urns) {
            if ($urns !== []) {
                $excluded[] = $facetList($facet, $urns);
            }
        }
        if ($excluded !== []) {
            $encoded .= ',exclude:(or:('.implode(',', $excluded).'))';
        }

        return $encoded.')';
    }

    public static function facetUrn(string $facet): string
    {
        return 'urn:li:adTargetingFacet:'.$facet;
    }

    /**
     * @param  list<array<string, mixed>>  $elements
     * @return list<LinkedInEntity>
     */
    private function entitiesFrom(array $elements, string $facet): array
    {
        $entities = [];
        foreach ($elements as $row) {
            $urn = $row['urn'] ?? null;
            $name = $row['name'] ?? null;
            if (is_string($urn) && $urn !== '' && is_string($name) && $name !== '') {
                $entities[] = new LinkedInEntity($urn, $name, $facet);
            }
        }

        return $entities;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function get(string $pathAndQuery): array
    {
        $response = $this->request($pathAndQuery, $this->token());
        if ($response->status() === 401 && $this->canRefresh()) {
            // Revoked or expired early: fetch a new token once.
            $this->cache->forget(self::TOKEN_CACHE_KEY);
            $response = $this->request($pathAndQuery, $this->token());
        }
        $response->throw();

        /** @var list<array<string, mixed>> $elements */
        $elements = array_values(array_filter((array) $response->json('elements', []), 'is_array'));

        return $elements;
    }

    private function request(string $pathAndQuery, string $token): Response
    {
        // Token in the Authorization header, never in the URL: URLs end up in exception messages and logs.
        return $this->http->timeout(30)
            ->withToken($token)
            ->withHeaders([
                'LinkedIn-Version' => $this->apiVersion,
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->get(self::BASE.$pathAndQuery);
    }

    private function canRefresh(): bool
    {
        return ! empty($this->clientId) && ! empty($this->clientSecret) && ! empty($this->refreshToken);
    }

    private function token(): string
    {
        if (! $this->canRefresh()) {
            return (string) $this->accessToken;
        }

        $cached = $this->cache->get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->http->asForm()->timeout(20)
            ->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $this->refreshToken,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ])
            ->throw();

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('LinkedIn OAuth answered without an access token.');
        }

        // Cache a little shorter than LinkedIn's lifetime so a token never expires mid-request.
        $ttl = max(60, (ResponseReader::of($response->json())->int('expires_in') ?? 3600) - 300);
        $this->cache->put(self::TOKEN_CACHE_KEY, $token, $ttl);

        return $token;
    }
}
