<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Data\LinkedInEntity;
use App\Enums\Platform;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;
use App\Support\Region;

/**
 * Turns the "linkedin" part of a targeting draft into a LinkedIn block with validated entities, locations,
 * profile language and an audience count.
 *
 * How the block combines on LinkedIn (see toApiCriteria): entities of one facet are OR; job titles, skills
 * and job functions together form the role (OR); locations, profile language, role, seniority, industry and
 * company size are combined with AND. Age and gender are never targeted on LinkedIn.
 */
final class LinkedInSpecBuilder
{
    /** Draft key => LinkedIn facet. */
    private const FACETS = [
        'job_title_terms' => 'titles',
        'skill_terms' => 'skills',
        'job_function_terms' => 'jobFunctions',
        'seniority_terms' => 'seniorities',
        'industry_terms' => 'industries',
        'company_size_terms' => 'staffCountRanges',
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private array $localeCache = [];

    /** @var array<string, LinkedInEntity|null> */
    private array $locationCache = [];

    public function __construct(
        private readonly LinkedInOptionValidator $validator,
        private readonly LinkedInTargeting $targeting,
    ) {}

    /**
     * @param  array<string, mixed>  $draft  the "linkedin" part of the targeting draft
     * @return array<string, mixed>
     */
    public function build(Project $project, Persona $persona, array $draft, WarningBag $warnings): array
    {
        $entities = [];
        foreach (self::FACETS as $key => $facet) {
            $entities[$facet] = $this->validated(self::strings($draft[$key] ?? []), $facet, $persona, $warnings);
        }
        $exclusions = $this->withoutTargeted(
            $this->validated(self::strings($draft['exclusion_title_terms'] ?? []), 'titles', $persona, $warnings),
            array_merge(...array_values($entities)),
        );

        [$locations, $unresolved, $restrictions] = $this->locations($project, $persona, $warnings);
        $expansion = is_array($draft['audience_expansion'] ?? null) ? $draft['audience_expansion'] : [];

        return [
            'locations' => $locations,
            'unresolved_locations' => $unresolved,
            'interface_locales' => $this->locales($project->language),
            'job_titles' => $entities['titles'],
            'skills' => $entities['skills'],
            'job_functions' => $entities['jobFunctions'],
            'seniorities' => $entities['seniorities'],
            'industries' => $entities['industries'],
            'company_sizes' => $entities['staffCountRanges'],
            'exclusions' => $exclusions,
            'audience_expansion' => [
                'enabled' => (bool) ($expansion['enabled'] ?? false),
                'rationale' => (string) ($expansion['rationale'] ?? ''),
            ],
            'rationale' => (string) ($draft['rationale'] ?? ''),
            'audience_count' => ['total' => null, 'status' => 'unavailable'],
            'restrictions_applied' => $restrictions,
        ];
    }

    /**
     * What a negative persona contributes to the other personas' LinkedIn exclusions: its job titles and industries.
     *
     * @param  array<string, mixed>  $draft
     * @return list<array<string, mixed>>
     */
    public function exclusionContributions(Persona $persona, array $draft, WarningBag $warnings): array
    {
        return array_merge(
            $this->validated(array_merge(self::strings($draft['job_title_terms'] ?? []), self::strings($draft['exclusion_title_terms'] ?? [])), 'titles', $persona, $warnings),
            $this->validated(self::strings($draft['industry_terms'] ?? []), 'industries', $persona, $warnings),
        );
    }

    /**
     * Add contributed exclusions, never excluding what the persona targets or already excludes.
     *
     * @param  array<string, mixed>  $linkedin
     * @param  list<array<string, mixed>>  $contributions
     * @return array<string, mixed>
     */
    public function applyExclusions(array $linkedin, array $contributions): array
    {
        $targeted = array_merge(...array_map(
            static fn (string $key): array => array_values((array) ($linkedin[$key] ?? [])),
            ['job_titles', 'skills', 'job_functions', 'seniorities', 'industries', 'company_sizes'],
        ));
        $existing = array_values((array) $linkedin['exclusions']);
        $linkedin['exclusions'] = array_merge($existing, $this->withoutTargeted($contributions, array_merge($targeted, $existing)));

        return $linkedin;
    }

    /**
     * @param  array<string, mixed>  $linkedin
     * @return array{total: int|null, status: string}
     */
    public function checkAudience(Project $project, Persona $persona, array $linkedin, WarningBag $warnings): array
    {
        $total = $linkedin['locations'] === [] ? null : $this->targeting->audienceCount(self::toApiCriteria($linkedin));

        if ($total === null) {
            $warnings->add(WarningCode::ReachUnavailable, WarningSeverity::Info, 'LinkedIn did not return an audience count for this audience.', Platform::LinkedIn, $persona->public_id);

            return ['total' => null, 'status' => 'unavailable'];
        }

        /** @var array{min: int, max: int} $thresholds */
        $thresholds = config('felt.linkedin_audience_thresholds.'.$project->reach->value);
        $hardMin = (int) config('felt.linkedin_min_audience');

        if ($total < $hardMin) {
            $warnings->add(
                WarningCode::AudienceTooSmall,
                WarningSeverity::Critical,
                sprintf('LinkedIn counts %s members for this audience; LinkedIn does not run campaigns below %s. Remove job titles, skills or company sizes.', number_format($total), number_format($hardMin)),
                Platform::LinkedIn,
                $persona->public_id,
                ['total' => $total],
            );

            return ['total' => $total, 'status' => 'too_small'];
        }

        if ($total < $thresholds['min']) {
            $warnings->add(
                WarningCode::AudienceTooSmall,
                WarningSeverity::Warning,
                sprintf('LinkedIn counts %s members, below %s for a %s campaign. Broaden titles, seniorities or company sizes, or enable audience expansion.', number_format($total), number_format($thresholds['min']), strtolower($project->reach->label())),
                Platform::LinkedIn,
                $persona->public_id,
                ['total' => $total],
            );

            return ['total' => $total, 'status' => 'too_small'];
        }

        if ($total > $thresholds['max']) {
            $warnings->add(
                WarningCode::AudienceTooBroad,
                WarningSeverity::Warning,
                sprintf('LinkedIn counts %s members, above %s. Add job titles, seniorities or industries to narrow it.', number_format($total), number_format($thresholds['max'])),
                Platform::LinkedIn,
                $persona->public_id,
                ['total' => $total],
            );

            return ['total' => $total, 'status' => 'too_broad'];
        }

        return ['total' => $total, 'status' => 'ok'];
    }

    /**
     * Audience count criteria for a spec LinkedIn block.
     *
     * @param  array<string, mixed>  $linkedin
     * @return array{include: list<array<string, list<string>>>, exclude: array<string, list<string>>}
     */
    public static function toApiCriteria(array $linkedin): array
    {
        $urns = static fn (string $key): array => array_values(array_map(
            static fn (array $e): string => (string) $e['urn'],
            array_filter((array) ($linkedin[$key] ?? []), 'is_array'),
        ));

        $groups = [
            ['locations' => $urns('locations')],
            ['interfaceLocales' => $urns('interface_locales')],
            ['titles' => $urns('job_titles'), 'skills' => $urns('skills'), 'jobFunctions' => $urns('job_functions')],
            ['seniorities' => $urns('seniorities')],
            ['industries' => $urns('industries')],
            ['staffCountRanges' => $urns('company_sizes')],
        ];
        $include = [];
        foreach ($groups as $group) {
            $group = array_filter($group, static fn (array $list): bool => $list !== []);
            if ($group !== []) {
                $include[] = $group;
            }
        }

        $exclude = [];
        foreach ((array) ($linkedin['exclusions'] ?? []) as $entity) {
            if (is_array($entity)) {
                $exclude[(string) $entity['facet']][] = (string) $entity['urn'];
            }
        }

        return ['include' => $include, 'exclude' => $exclude];
    }

    /**
     * @param  list<string>  $terms
     * @return list<array<string, mixed>>
     */
    private function validated(array $terms, string $facet, Persona $persona, WarningBag $warnings): array
    {
        $result = $this->validator->validate($terms, $facet);
        $label = self::facetLabel($facet);

        foreach ($result['events'] as $event) {
            match ($event['outcome']) {
                'replaced' => $warnings->add(
                    WarningCode::LinkedInOptionReplaced,
                    WarningSeverity::Info,
                    sprintf('"%s" is not a LinkedIn %s; replaced by the closest real option "%s".', $event['term'], $label, $event['replacement'] ?? ''),
                    Platform::LinkedIn,
                    $persona->public_id,
                    $event,
                ),
                'dropped' => $warnings->add(
                    WarningCode::LinkedInOptionDropped,
                    WarningSeverity::Warning,
                    sprintf('"%s" does not exist as a LinkedIn %s and was dropped.', $event['term'], $label),
                    Platform::LinkedIn,
                    $persona->public_id,
                    $event,
                ),
                'sensitive' => $warnings->add(
                    WarningCode::SensitiveAttributeExcluded,
                    WarningSeverity::Critical,
                    sprintf('"%s" would target people by %s. Sensitive segments are not allowed and were excluded.', $event['replacement'] ?? $event['term'], SensitiveAttributeGuard::label($event['category'] ?? '')),
                    Platform::LinkedIn,
                    $persona->public_id,
                    $event,
                ),
                default => null,
            };
        }

        return $result['items'];
    }

    /**
     * LinkedIn targets countries, regions and cities; it has no radius or postal code targeting.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>, 2: list<string>}
     */
    private function locations(Project $project, Persona $persona, WarningBag $warnings): array
    {
        $locations = [];
        $unresolved = [];
        $restrictions = [];

        foreach ($project->regionList() as $region) {
            $entity = match ($region->type) {
                'country' => $this->country($region->country),
                'postal_codes' => null,
                default => $this->cityOrRegion($region),
            };

            if ($region->type === 'radius' && $entity !== null) {
                $restrictions[] = sprintf('LinkedIn has no radius targeting: "%s" uses the area of %s.', $region->label, $entity->name);
            }

            if ($entity === null) {
                // Fall back to the country, so the audience is still usable, and say so.
                $entity = $this->country($region->country);
                $unresolved[] = $region->label.', '.$region->country;
                $warnings->add(
                    WarningCode::LinkedInLocationUnresolved,
                    WarningSeverity::Warning,
                    $region->type === 'postal_codes'
                        ? sprintf('LinkedIn has no postal code targeting: "%s" is targeted as %s. Narrow it by city in Campaign Manager if needed.', $region->label, Locale::countryName($region->country))
                        : sprintf('"%s" was not found as a LinkedIn location and is targeted as %s. Set the location manually in Campaign Manager.', $region->label, Locale::countryName($region->country)),
                    Platform::LinkedIn,
                    $persona->public_id,
                );
            }

            if ($entity !== null && ! in_array($entity->urn, array_column($locations, 'urn'), true)) {
                $locations[] = LinkedInOptionValidator::item($entity, $region->label, 'exact');
            }
        }

        return [$locations, array_values(array_unique($unresolved)), $restrictions];
    }

    /** City or region label, then its first part ("München-Haidhausen (+8 km)" → "München"). */
    private function cityOrRegion(Region $region): ?LinkedInEntity
    {
        $label = trim((string) preg_replace('/\s*\(.*\)\s*$/', '', $region->label));
        $first = trim(strtok($label, '-,/') ?: $label);

        return $this->location($label, $region->country) ?? ($first !== $label ? $this->location($first, $region->country) : null);
    }

    private function country(string $country): ?LinkedInEntity
    {
        return $this->location(Locale::countryName($country), $country, true);
    }

    /**
     * The first typeahead result for the query: the country itself, or a place inside it ("…, Germany").
     * A city or region query never resolves to the bare country, which would widen it without a warning.
     */
    private function location(string $query, string $country, bool $isCountry = false): ?LinkedInEntity
    {
        $key = ($isCountry ? 'country:' : $country.':').mb_strtolower($query);
        if (array_key_exists($key, $this->locationCache)) {
            return $this->locationCache[$key];
        }

        $countryName = mb_strtolower(Locale::countryName($country));
        foreach ($this->targeting->search('locations', $query, 5) as $entity) {
            $name = mb_strtolower($entity->name);
            if ($isCountry ? $name === $countryName : str_ends_with($name, ', '.$countryName)) {
                return $this->locationCache[$key] = $entity;
            }
        }

        return $this->locationCache[$key] = null;
    }

    /**
     * Profile language: the project language among LinkedIn's interface locales.
     *
     * @return list<array<string, mixed>>
     */
    private function locales(string $language): array
    {
        $name = Locale::languageName($language);
        if (! isset($this->localeCache[$name])) {
            $this->localeCache[$name] = [];
            foreach ($this->targeting->entities('interfaceLocales') as $entity) {
                if (mb_strtolower($entity->name) === mb_strtolower($name)) {
                    $this->localeCache[$name] = [LinkedInOptionValidator::item($entity, $name, 'exact')];
                    break;
                }
            }
        }

        return $this->localeCache[$name];
    }

    /**
     * @param  list<array<string, mixed>>  $entities
     * @param  list<array<string, mixed>>  $targeted
     * @return list<array<string, mixed>>
     */
    private function withoutTargeted(array $entities, array $targeted): array
    {
        $taken = array_column($targeted, 'urn');
        $kept = [];
        foreach ($entities as $entity) {
            if (! in_array($entity['urn'], $taken, true)) {
                $kept[] = $entity;
                $taken[] = $entity['urn'];
            }
        }

        return $kept;
    }

    public static function facetLabel(string $facet): string
    {
        return match ($facet) {
            'titles' => 'job title',
            'skills' => 'skill',
            'jobFunctions' => 'job function',
            'seniorities' => 'seniority',
            'industries' => 'industry',
            'staffCountRanges' => 'company size',
            'locations' => 'location',
            default => 'targeting option',
        };
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return array_values(array_filter(
            array_map(static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '', is_array($value) ? $value : []),
            static fn (string $v): bool => $v !== '',
        ));
    }
}
