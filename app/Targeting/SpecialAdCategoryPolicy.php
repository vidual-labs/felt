<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Enums\SpecialAdCategory;

/**
 * Applies Meta's targeting restrictions for special ad categories to a Meta block.
 *
 * Employment, housing and financial products: no age or gender targeting (18–65+, all genders),
 * no postal code targeting, a minimum radius of 15 miles (~25 km) around locations,
 * no detailed targeting exclusions and no lookalike audiences.
 * Social issues/politics: no automatic targeting restriction, but authorisation and a
 * "Paid for by" disclaimer are required.
 */
final class SpecialAdCategoryPolicy
{
    public const MIN_RADIUS_KM = 25;

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<SpecialAdCategory>  $categories
     * @return array<string, mixed>
     */
    public function apply(array $meta, array $categories): array
    {
        $restricting = array_filter($categories, static fn (SpecialAdCategory $c): bool => $c->restrictsDetailedTargeting());
        $applied = [];

        if ($restricting !== []) {
            if ($meta['age_min'] !== 18 || $meta['age_max'] !== 65) {
                $applied[] = sprintf('Age range widened from %d–%d to 18–65+.', $meta['age_min'], $meta['age_max']);
            }
            $meta['age_min'] = 18;
            $meta['age_max'] = 65;

            if ($meta['genders'] !== []) {
                $applied[] = 'Gender targeting removed.';
            }
            $meta['genders'] = [];

            if ($meta['geo_locations']['zips'] !== []) {
                $applied[] = 'Postal code targeting removed.';
                $meta['geo_locations']['zips'] = [];
            }

            foreach ($meta['geo_locations']['custom_locations'] as $i => $location) {
                if ($location['radius'] < self::MIN_RADIUS_KM) {
                    $meta['geo_locations']['custom_locations'][$i]['radius'] = self::MIN_RADIUS_KM;
                    $applied[] = sprintf('Radius around %s raised to %d km (15 miles).', $location['name'], self::MIN_RADIUS_KM);
                }
            }

            if ($meta['exclusions']['interests'] !== [] || $meta['exclusions']['behaviors'] !== []) {
                $applied[] = 'Detailed targeting exclusions removed.';
            }
            $meta['exclusions']['interests'] = [];
            $meta['exclusions']['behaviors'] = [];

            if ($meta['lookalikes'] !== []) {
                $applied[] = 'Lookalike audiences removed (not available for this category).';
            }
            $meta['lookalikes'] = [];

            $applied[] = 'Meta may reject further detailed targeting options for this category; review them in Ads Manager.';
        }

        if (in_array(SpecialAdCategory::SocialIssuesPolitics, $categories, true)) {
            $applied[] = 'Ads about social issues, elections or politics need advertiser authorisation and a "Paid for by" disclaimer.';
        }

        $meta['restrictions_applied'] = array_values(array_unique(array_merge($meta['restrictions_applied'] ?? [], $applied)));

        return $meta;
    }
}
