<?php

declare(strict_types=1);

namespace App\Connectors\Fake;

use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Data\LinkedInEntity;
use App\Fakes\FakeLinkedInCatalog;

/**
 * Searches the fixed fake LinkedIn catalog. Matching mimics a typeahead: exact names and aliases first,
 * then names that contain the query, then loosely similar names.
 */
final class FakeLinkedInTargeting implements LinkedInTargeting
{
    /** Share of the members left by each targeted facet, per selected entity (capped). */
    private const NARROWING = [
        'titles' => 0.012, 'skills' => 0.03, 'industries' => 0.04, 'jobFunctions' => 0.07,
        'seniorities' => 0.12, 'staffCountRanges' => 0.13, 'interfaceLocales' => 0.85,
    ];

    public function isFake(): bool
    {
        return true;
    }

    public function search(string $facet, string $query, int $limit = 10): array
    {
        $query = mb_strtolower(trim($query));
        if ($query === '') {
            return [];
        }

        $candidates = array_map(
            static fn (array $e): array => [$e[0], $e[1], $e[2]],
            FakeLinkedInCatalog::SEARCHED[$facet] ?? array_map(static fn (array $e): array => [$e[0], $e[1], []], FakeLinkedInCatalog::LISTED[$facet] ?? []),
        );

        $scored = [];
        foreach ($candidates as [$urn, $name, $aliases]) {
            $best = 0.0;
            foreach ([$name, ...$aliases] as $label) {
                $candidate = mb_strtolower($label);
                similar_text($query, $candidate, $percent);
                $score = match (true) {
                    $candidate === $query => 100.0,
                    str_starts_with($candidate, $query.',') => 95.0,
                    str_contains($candidate, $query) || str_contains($query, $candidate) => 80.0 + $percent / 10,
                    default => $percent,
                };
                $best = max($best, $score);
            }
            if ($best >= 55) {
                $scored[] = [$best, new LinkedInEntity($urn, $name, $facet)];
            }
        }
        usort($scored, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_slice(array_map(static fn (array $s): LinkedInEntity => $s[1], $scored), 0, $limit);
    }

    public function entities(string $facet): array
    {
        return array_map(
            static fn (array $e): LinkedInEntity => new LinkedInEntity($e[0], $e[1], $facet),
            FakeLinkedInCatalog::LISTED[$facet] ?? array_map(static fn (array $e): array => [$e[0], $e[1]], FakeLinkedInCatalog::SEARCHED[$facet] ?? []),
        );
    }

    public function audienceCount(array $criteria): ?int
    {
        $locations = [];
        foreach ($criteria['include'] as $group) {
            $locations = array_merge($locations, $group['locations'] ?? []);
        }
        if ($locations === []) {
            return null;
        }

        $members = 0;
        foreach ($locations as $urn) {
            $members += FakeLinkedInCatalog::MEMBERS[$urn] ?? FakeLinkedInCatalog::CITY_MEMBERS;
        }

        // Each AND group narrows the audience; inside a group the facets add up (OR).
        foreach ($criteria['include'] as $group) {
            unset($group['locations']);
            $share = 0.0;
            foreach ($group as $facet => $urns) {
                $share += (self::NARROWING[$facet] ?? 0.1) * count($urns);
            }
            if ($share > 0) {
                $members *= min(0.7, $share);
            }
        }
        foreach ($criteria['exclude'] as $urns) {
            $members *= max(0.5, 1 - 0.02 * count($urns));
        }

        return (int) round($members);
    }
}
