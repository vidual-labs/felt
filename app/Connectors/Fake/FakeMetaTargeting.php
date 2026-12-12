<?php

declare(strict_types=1);

namespace App\Connectors\Fake;

use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Data\ReachEstimate;
use App\Connectors\Data\TargetingOption;
use App\Fakes\FakeCatalog;

/**
 * Searches the fixed fake catalog. Matching mimics the Marketing API: exact and partial name
 * matches first, then loosely similar names.
 */
final class FakeMetaTargeting implements MetaTargeting
{
    private const LOCALES = [
        'german' => [['key' => 5, 'name' => 'German']],
        'english' => [['key' => 6, 'name' => 'English (US)'], ['key' => 24, 'name' => 'English (UK)']],
        'french' => [['key' => 9, 'name' => 'French (France)']],
        'italian' => [['key' => 10, 'name' => 'Italian']],
    ];

    public function isFake(): bool
    {
        return true;
    }

    public function search(string $query, string $type, int $limit = 10): array
    {
        $query = mb_strtolower(trim($query));
        if ($query === '') {
            return [];
        }

        $scored = [];
        foreach (FakeCatalog::META_OPTIONS as [$id, $name, $optionType, $path, $lower]) {
            if ($optionType !== $type) {
                continue;
            }
            $candidate = mb_strtolower($name);
            similar_text($query, $candidate, $percent);
            $score = match (true) {
                $candidate === $query => 100.0,
                str_contains($candidate, $query) || str_contains($query, $candidate) => 80.0 + $percent / 10,
                default => $percent,
            };
            if ($score >= 55) {
                $scored[] = [$score, new TargetingOption($id, $name, $optionType, $path, $lower, (int) round($lower * 1.18))];
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_slice(array_map(static fn (array $s): TargetingOption => $s[1], $scored), 0, $limit);
    }

    public function locales(string $languageName): array
    {
        return self::LOCALES[mb_strtolower($languageName)] ?? [];
    }

    public function reachEstimate(array $targetingSpec): ?ReachEstimate
    {
        $geo = (array) ($targetingSpec['geo_locations'] ?? []);
        $people = 0;

        foreach ((array) ($geo['countries'] ?? []) as $country) {
            $people += FakeCatalog::POPULATION[(string) $country] ?? 5_000_000;
        }
        foreach ((array) ($geo['custom_locations'] ?? []) as $location) {
            $radius = (float) ($location['radius'] ?? 10);
            $people += (int) min(3_000_000, M_PI * $radius * $radius * 450);
        }
        foreach ((array) ($geo['regions'] ?? []) as $region) {
            $people += 2_500_000;
        }
        foreach ((array) ($geo['zips'] ?? []) as $zip) {
            $people += 15_000;
        }
        if ($people === 0) {
            return null;
        }

        // Meta users share of the population, age span and interest narrowing.
        $ageMin = (int) ($targetingSpec['age_min'] ?? 18);
        $ageMax = (int) ($targetingSpec['age_max'] ?? 65);
        $ageShare = max(0.05, min(1.0, ($ageMax - $ageMin) / 47));

        $flexible = (array) ($targetingSpec['flexible_spec'][0] ?? []);
        $interestCount = count((array) ($flexible['interests'] ?? [])) + count((array) ($flexible['behaviors'] ?? []));
        $interestShare = $interestCount === 0 ? 1.0 : min(0.6, 0.06 * $interestCount + 0.04);

        $upper = (int) round($people * 0.72 * $ageShare * $interestShare);

        return new ReachEstimate((int) round($upper * 0.85), $upper);
    }
}
