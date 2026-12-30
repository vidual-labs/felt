<?php

declare(strict_types=1);

namespace App\Connectors\Live;

use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Data\TikTokOption;
use App\Support\ResponseReader;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * TikTok API for Business (Marketing API v1.3): interest and action categories, locations, languages and
 * audience size.
 *
 * Needs an advertiser id and a long-lived access token of an app with access to the advertiser. The token goes
 * in the Access-Token header. Answers use TikTok's envelope {code, message, request_id, data}; code 0 is
 * success. The lists are cached for a day: they change rarely and listing them is slow.
 *
 * Field names inside "data" are read leniently (e.g. "interest_category_id" or "id"), because the documented
 * names differ between API versions.
 */
final class TikTokMarketingTargeting implements TikTokTargeting
{
    private const BASE = 'https://business-api.tiktok.com/open_api/v1.3';

    private const CACHE_TTL = 86_400;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
        private readonly string $accessToken,
        private readonly string $advertiserId,
    ) {}

    public function isFake(): bool
    {
        return false;
    }

    public function interestCategories(): array
    {
        return $this->cached('interests', function (): array {
            $options = [];
            foreach ($this->rows($this->get('/tool/interest_category/', ['version' => 2, 'language' => 'en'])) as $row) {
                $option = self::option($row, ['interest_category_id', 'id'], ['interest_category_name', 'name'], 'interest');
                if ($option !== null) {
                    $options[] = $option;
                }
            }

            return $options;
        });
    }

    public function actionCategories(string $type): array
    {
        $scene = self::SCENES[$type] ?? null;
        if ($scene === null) {
            return [];
        }

        return $this->cached('actions:'.$type, function () use ($scene, $type): array {
            $options = [];
            foreach ($this->rows($this->get('/tool/action_category/', [])) as $row) {
                if (($row->text('action_scene') ?? $scene) !== $scene) {
                    continue;
                }
                $option = self::option($row, ['action_category_id', 'id'], ['action_category_name', 'name'], $type);
                if ($option !== null) {
                    $options[] = $option;
                }
            }

            return $options;
        });
    }

    public function locations(): array
    {
        return $this->cached('locations', function (): array {
            $options = [];
            $rows = $this->rows($this->get('/tool/region/', [
                'placements' => json_encode(['PLACEMENT_TIKTOK']),
                'objective_type' => 'REACH',
            ]));
            foreach ($rows as $row) {
                $type = match (strtoupper($row->text('region_level', 'level') ?? '')) {
                    'COUNTRY' => 'country',
                    'PROVINCE', 'STATE' => 'province',
                    'CITY' => 'city',
                    default => null,
                };
                $code = $row->text('region_code', 'country_code') ?? '';
                $option = $type === null ? null : self::option($row, ['location_id', 'id'], ['name', 'location_name'], $type);
                if ($option !== null) {
                    $options[] = new TikTokOption($option->id, $option->name, $type, strlen($code) >= 2 ? strtoupper(substr($code, 0, 2)) : null);
                }
            }

            return $options;
        });
    }

    public function languages(): array
    {
        return $this->cached('languages', function (): array {
            $options = [];
            foreach ($this->rows($this->get('/tool/language/', [])) as $row) {
                $option = self::option($row, ['code', 'language_code'], ['name', 'language_name'], 'language');
                if ($option !== null) {
                    $options[] = $option;
                }
            }

            return $options;
        });
    }

    public function audienceSize(array $criteria): ?array
    {
        $actions = array_map(static fn (array $a): array => [
            'action_scene' => $a['scene'],
            'action_category_ids' => $a['category_ids'],
            'action_period' => $a['period_days'],
            ($a['scene'] === 'CREATOR_RELATED' ? 'creator_user_actions' : 'video_user_actions') => $a['user_actions'],
        ], $criteria['actions']);

        try {
            $data = ResponseReader::of($this->post('/ad/audience_size/estimate/', array_filter([
                'advertiser_id' => $this->advertiserId,
                'objective_type' => 'REACH',
                'placement_type' => 'PLACEMENT_TYPE_NORMAL',
                'placements' => ['PLACEMENT_TIKTOK'],
                'location_ids' => $criteria['location_ids'],
                'languages' => $criteria['languages'],
                'age_groups' => $criteria['age_groups'],
                'gender' => $criteria['gender'],
                'interest_category_ids' => $criteria['interest_category_ids'],
                'actions' => $actions,
            ], static fn (mixed $v): bool => $v !== [])));
        } catch (Throwable) {
            return null;
        }

        // The range sits in "user_count" or directly in "data".
        $count = $data->object('user_count');
        $lower = $count->int('lower_end', 'lower') ?? $data->int('lower_end', 'lower');
        $upper = $count->int('upper_end', 'upper') ?? $data->int('upper_end', 'upper');

        return $lower !== null && $upper !== null ? ['lower' => $lower, 'upper' => $upper] : null;
    }

    /**
     * @param  list<string>  $idKeys
     * @param  list<string>  $nameKeys
     */
    private static function option(ResponseReader $row, array $idKeys, array $nameKeys, string $type): ?TikTokOption
    {
        $id = $row->text(...$idKeys);
        $name = trim($row->text(...$nameKeys) ?? '');

        return $id !== null && $name !== '' ? new TikTokOption($id, $name, $type) : null;
    }

    /**
     * The first list of objects inside "data" ("list", "interest_categories", "region_info", …), or data itself.
     *
     * @param  array<string, mixed>  $data
     * @return list<ResponseReader>
     */
    private function rows(array $data): array
    {
        $candidates = array_is_list($data) ? [$data] : array_values(array_filter($data, 'is_array'));
        foreach ($candidates as $candidate) {
            if (array_is_list($candidate) && $candidate !== [] && is_array($candidate[0])) {
                return array_map(ResponseReader::of(...), array_values(array_filter($candidate, 'is_array')));
            }
        }

        return [];
    }

    /**
     * @param  callable(): list<TikTokOption>  $load
     * @return list<TikTokOption>
     */
    private function cached(string $key, callable $load): array
    {
        // Plain arrays in the cache, not objects: the cache store need not allow unserialising classes.
        $key = 'felt:tiktok:'.$this->advertiserId.':'.$key;
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            $options = [];
            foreach ($cached as $row) {
                [$id, $name, $type, $countryCode] = is_array($row) ? array_pad(array_values($row), 4, null) : [null, null, null, null];
                if (is_string($id) && is_string($name) && is_string($type)) {
                    $options[] = new TikTokOption($id, $name, $type, is_string($countryCode) ? $countryCode : null);
                }
            }

            return $options;
        }

        $options = $load();
        if ($options !== []) {
            $this->cache->put($key, array_map(static fn (TikTokOption $o): array => [$o->id, $o->name, $o->type, $o->countryCode], $options), self::CACHE_TTL);
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query): array
    {
        // Token in the header, never in the URL: URLs end up in exception messages and logs.
        return $this->data($this->http->timeout(30)
            ->withHeaders(['Access-Token' => $this->accessToken])
            ->get(self::BASE.$path, ['advertiser_id' => $this->advertiserId] + $query));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        return $this->data($this->http->timeout(30)
            ->withHeaders(['Access-Token' => $this->accessToken])
            ->asJson()
            ->post(self::BASE.$path, $body));
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Response $response): array
    {
        $response->throw();
        $envelope = ResponseReader::of($response->json());
        $code = $envelope->int('code') ?? 0;
        if ($code !== 0) {
            throw new RuntimeException(sprintf('TikTok API error %d: %s', $code, $envelope->text('message') ?? 'unknown error'));
        }

        $data = $response->json('data');

        return is_array($data) ? $data : [];
    }
}
