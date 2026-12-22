<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Enums\SpecialAdCategory;
use App\Targeting\Blocks\MetaBlock;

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
     * @param  list<SpecialAdCategory>  $categories
     */
    public function apply(MetaBlock $meta, array $categories): MetaBlock
    {
        $applied = [];

        if (array_filter($categories, static fn (SpecialAdCategory $c): bool => $c->restrictsDetailedTargeting()) !== []) {
            [$meta, $applied] = $this->restrict($meta);
        }

        if (in_array(SpecialAdCategory::SocialIssuesPolitics, $categories, true)) {
            $applied[] = 'Ads about social issues, elections or politics need advertiser authorisation and a "Paid for by" disclaimer.';
        }

        return $meta->with(restrictionsApplied: array_values(array_unique([...$meta->restrictionsApplied, ...$applied])));
    }

    /**
     * @return array{MetaBlock, list<string>} the restricted block and what was changed
     */
    private function restrict(MetaBlock $meta): array
    {
        $applied = [];

        if ($meta->ageMin !== 18 || $meta->ageMax !== 65) {
            $applied[] = sprintf('Age range widened from %d–%d to 18–65+.', $meta->ageMin, $meta->ageMax);
        }
        if ($meta->genders !== []) {
            $applied[] = 'Gender targeting removed.';
        }

        $geo = $meta->geoLocations;
        if ($geo['zips'] !== []) {
            $applied[] = 'Postal code targeting removed.';
        }
        $geo['zips'] = [];

        $locations = [];
        foreach ($geo['custom_locations'] as $location) {
            if ($location['radius'] < self::MIN_RADIUS_KM) {
                $location['radius'] = self::MIN_RADIUS_KM;
                $applied[] = sprintf('Radius around %s raised to %d km (15 miles).', $location['name'], self::MIN_RADIUS_KM);
            }
            $locations[] = $location;
        }
        $geo['custom_locations'] = $locations;

        $exclusions = $meta->exclusions;
        if ($exclusions['interests'] !== [] || $exclusions['behaviors'] !== []) {
            $applied[] = 'Detailed targeting exclusions removed.';
        }
        $exclusions['interests'] = [];
        $exclusions['behaviors'] = [];

        if ($meta->lookalikes !== []) {
            $applied[] = 'Lookalike audiences removed (not available for this category).';
        }
        $applied[] = 'Meta may reject further detailed targeting options for this category; review them in Ads Manager.';

        return [
            $meta->with(ageMin: 18, ageMax: 65, genders: [], geoLocations: $geo, exclusions: $exclusions, lookalikes: []),
            $applied,
        ];
    }
}
