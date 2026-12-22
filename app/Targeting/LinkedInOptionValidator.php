<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Data\LinkedInEntity;

/**
 * Hard rule, as for Meta: every LinkedIn targeting entity in a spec must exist in the Marketing API.
 *
 * Listed facets (job functions, seniorities, company sizes, industries, locales) are matched against their
 * full list, searched facets (titles, skills) through typeahead. An exact name is kept, otherwise the closest
 * real entity above MetaInterestValidator::MIN_SIMILARITY replaces it, otherwise the term is dropped.
 * Sensitive entities ("Religious Institutions", "Political Organizations", …) are excluded even if they exist.
 *
 * @phpstan-type ValidatedEntity array{urn: string, name: string, facet: string, validated: true, source_term: string, match: string}
 */
final class LinkedInOptionValidator
{
    /** @var array<string, list<LinkedInEntity>> */
    private array $cache = [];

    public function __construct(
        private readonly LinkedInTargeting $targeting,
        private readonly SensitiveAttributeGuard $guard,
    ) {}

    /**
     * @param  list<string>  $terms
     * @return array{items: list<ValidatedEntity>, events: list<array{term: string, facet: string, outcome: string, replacement?: string, category?: string}>}
     */
    public function validate(array $terms, string $facet): array
    {
        $items = [];
        $events = [];
        $seen = [];

        foreach ($terms as $term) {
            $term = trim($term);
            if ($term === '') {
                continue;
            }

            $category = $this->guard->check($term);
            if ($category !== null) {
                $events[] = ['term' => $term, 'facet' => $facet, 'outcome' => 'sensitive', 'category' => $category];

                continue;
            }

            $found = $this->bestMatch($term, $facet);
            if ($found === null) {
                $events[] = ['term' => $term, 'facet' => $facet, 'outcome' => 'dropped'];

                continue;
            }
            [$entity, $match] = $found;

            $category = $this->guard->check($entity->name);
            if ($category !== null) {
                $events[] = ['term' => $term, 'facet' => $facet, 'outcome' => 'sensitive', 'category' => $category, 'replacement' => $entity->name];

                continue;
            }

            if ($match === 'replaced') {
                $events[] = ['term' => $term, 'facet' => $facet, 'outcome' => 'replaced', 'replacement' => $entity->name];
            }

            if (isset($seen[$entity->urn])) {
                continue;
            }
            $seen[$entity->urn] = true;

            $items[] = self::item($entity, $term, $match);
        }

        return ['items' => $items, 'events' => $events];
    }

    /**
     * @param  'exact'|'replaced'  $match
     * @return ValidatedEntity
     */
    public static function item(LinkedInEntity $entity, string $term, string $match): array
    {
        return [
            'urn' => $entity->urn,
            'name' => $entity->name,
            'facet' => $entity->facet,
            'validated' => true,
            'source_term' => $term,
            'match' => $match,
        ];
    }

    /**
     * @return array{0: LinkedInEntity, 1: 'exact'|'replaced'}|null
     */
    private function bestMatch(string $term, string $facet): ?array
    {
        $candidates = in_array($facet, LinkedInTargeting::LISTED_FACETS, true)
            ? $this->cache['list:'.$facet] ??= $this->targeting->entities($facet)
            : $this->cache[$facet.':'.mb_strtolower($term)] ??= $this->targeting->search($facet, $term, 10);

        $needle = mb_strtolower($term);
        $best = null;
        $bestScore = 0.0;

        foreach ($candidates as $entity) {
            $candidate = mb_strtolower($entity->name);
            if ($candidate === $needle) {
                return [$entity, 'exact'];
            }

            $score = MetaInterestValidator::similarity($needle, $candidate);
            if ($score > $bestScore) {
                $best = $entity;
                $bestScore = $score;
            }
        }

        return $best !== null && $bestScore >= MetaInterestValidator::MIN_SIMILARITY ? [$best, 'replaced'] : null;
    }

    /**
     * Throws if any entity of a LinkedIn block is not validated. Called before a spec is stored.
     *
     * @param  array<string, mixed>  $linkedin
     */
    public static function assertAllValidated(array $linkedin): void
    {
        foreach (['locations', 'interface_locales', 'job_titles', 'skills', 'job_functions', 'seniorities', 'industries', 'company_sizes', 'exclusions'] as $key) {
            foreach ((array) ($linkedin[$key] ?? []) as $item) {
                if (! is_array($item) || ($item['validated'] ?? false) !== true || empty($item['urn'])) {
                    throw new UnvalidatedInterestException('Refusing to output a LinkedIn targeting entity that was not validated against the Marketing API.');
                }
            }
        }
    }
}
