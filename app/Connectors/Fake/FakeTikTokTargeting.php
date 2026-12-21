<?php

declare(strict_types=1);

namespace App\Connectors\Fake;

use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Data\TikTokOption;
use App\Fakes\FakeTikTokCatalog;

/**
 * Serves the fixed fake TikTok catalog and a deterministic audience size.
 */
final class FakeTikTokTargeting implements TikTokTargeting
{
    /** Share of users per TikTok age group (18+). */
    private const AGE_SHARE = ['AGE_18_24' => 0.32, 'AGE_25_34' => 0.30, 'AGE_35_44' => 0.18, 'AGE_45_54' => 0.12, 'AGE_55_100' => 0.08];

    public function isFake(): bool
    {
        return true;
    }

    public function interestCategories(): array
    {
        return array_map(static fn (array $o): TikTokOption => new TikTokOption($o[0], $o[1], 'interest'), FakeTikTokCatalog::INTERESTS);
    }

    public function actionCategories(string $type): array
    {
        if (! isset(self::SCENES[$type])) {
            return [];
        }

        // The same categories serve both scenes; ids differ per scene, as rules are scene-specific.
        $suffix = $type === 'creator_interaction' ? '2' : '1';

        return array_map(static fn (array $o): TikTokOption => new TikTokOption($o[0].$suffix, $o[1], $type), FakeTikTokCatalog::ACTIONS);
    }

    public function locations(): array
    {
        $locations = [];
        foreach (FakeTikTokCatalog::LOCATIONS as [$id, $name, $type, $country, $aliases]) {
            $locations[] = new TikTokOption($id, $name, $type, $country);
            // Local names are offered as separate labels of the same location, as a localised list would.
            foreach ($aliases as $alias) {
                $locations[] = new TikTokOption($id, $alias, $type, $country);
            }
        }

        return $locations;
    }

    public function languages(): array
    {
        return array_map(static fn (array $l): TikTokOption => new TikTokOption($l[0], $l[1], 'language'), FakeTikTokCatalog::LANGUAGES);
    }

    public function audienceSize(array $criteria): ?array
    {
        if ($criteria['location_ids'] === []) {
            return null;
        }

        $users = 0;
        foreach (array_unique($criteria['location_ids']) as $id) {
            $users += FakeTikTokCatalog::USERS[$id] ?? FakeTikTokCatalog::CITY_USERS;
        }

        $ageShare = 0.0;
        foreach ($criteria['age_groups'] === [] ? array_keys(self::AGE_SHARE) : $criteria['age_groups'] as $group) {
            $ageShare += self::AGE_SHARE[$group] ?? 0.0;
        }
        $users *= $ageShare;
        if ($criteria['gender'] !== 'GENDER_UNLIMITED') {
            $users *= 0.5;
        }
        if ($criteria['languages'] !== []) {
            $users *= 0.9;
        }

        // Interests and behaviours are combined with OR: each adds to the share, capped.
        $selected = count($criteria['interest_category_ids']);
        foreach ($criteria['actions'] as $action) {
            $selected += count($action['category_ids']);
        }
        if ($selected > 0) {
            $users *= min(0.6, 0.06 * $selected);
        }

        $users = (int) round($users);

        return ['lower' => (int) round($users * 0.85), 'upper' => (int) round($users * 1.15)];
    }
}
