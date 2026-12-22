<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Connectors\Contracts\MetaTargeting;
use App\Enums\Platform;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;
use App\Targeting\Blocks\MetaBlock;

/**
 * Fetches a Meta reach estimate per persona and warns on audiences that are too small or too broad.
 */
final class ReachChecker
{
    public function __construct(private readonly MetaTargeting $targeting) {}

    /**
     * @return array{lower: int|null, upper: int|null, status: string}
     */
    public function check(Project $project, Persona $persona, MetaBlock $meta, WarningBag $warnings): array
    {
        $estimate = $this->targeting->reachEstimate(self::toApiSpec($meta));

        if ($estimate === null) {
            $warnings->add(WarningCode::ReachUnavailable, WarningSeverity::Info, 'Meta did not return a reach estimate for this audience.', Platform::Meta, $persona->public_id);

            return ['lower' => null, 'upper' => null, 'status' => 'unavailable'];
        }

        /** @var array{min: int, max: int} $thresholds */
        $thresholds = config('felt.reach_thresholds.'.$project->reach->value);
        $status = 'ok';

        if ($estimate->upper < $thresholds['min']) {
            $status = 'too_small';
            $warnings->add(
                WarningCode::AudienceTooSmall,
                WarningSeverity::Warning,
                sprintf('Estimated Meta reach of %s–%s is below %s for a %s campaign. Broaden interests, age or location.', number_format($estimate->lower), number_format($estimate->upper), number_format($thresholds['min']), strtolower($project->reach->label())),
                Platform::Meta,
                $persona->public_id,
                ['lower' => $estimate->lower, 'upper' => $estimate->upper],
            );
        } elseif ($estimate->lower > $thresholds['max']) {
            $status = 'too_broad';
            $warnings->add(
                WarningCode::AudienceTooBroad,
                WarningSeverity::Warning,
                sprintf('Estimated Meta reach of %s–%s is above %s. Narrow the audience or rely on Advantage+ with strong creative.', number_format($estimate->lower), number_format($estimate->upper), number_format($thresholds['max'])),
                Platform::Meta,
                $persona->public_id,
                ['lower' => $estimate->lower, 'upper' => $estimate->upper],
            );
        }

        return ['lower' => $estimate->lower, 'upper' => $estimate->upper, 'status' => $status];
    }

    /**
     * Convert a spec Meta block into a Marketing API targeting spec.
     *
     * @return array<string, mixed>
     */
    public static function toApiSpec(MetaBlock $meta): array
    {
        $option = static fn (array $item): array => ['id' => $item['id'], 'name' => $item['name']];
        $geo = array_filter([
            'countries' => $meta->geoLocations['countries'],
            'custom_locations' => array_map(static fn (array $l): array => [
                'latitude' => $l['latitude'],
                'longitude' => $l['longitude'],
                'radius' => $l['radius'],
                'distance_unit' => $l['distance_unit'],
            ], $meta->geoLocations['custom_locations']),
            'zips' => array_map(static fn (array $z): array => ['key' => $z['key']], $meta->geoLocations['zips']),
        ]);

        $flexible = array_filter([
            'interests' => array_map($option, $meta->interests),
            'behaviors' => array_map($option, $meta->behaviors),
        ]);

        $exclusions = array_filter([
            'interests' => array_map($option, $meta->exclusions['interests']),
            'behaviors' => array_map($option, $meta->exclusions['behaviors']),
        ]);

        return array_filter([
            'geo_locations' => $geo,
            'age_min' => $meta->ageMin,
            'age_max' => $meta->ageMax,
            'genders' => $meta->genders,
            'locales' => array_map(static fn (array $l): int => $l['key'], $meta->locales),
            'flexible_spec' => $flexible !== [] ? [$flexible] : [],
            'exclusions' => $exclusions,
        ], static fn (mixed $v): bool => $v !== []);
    }
}
