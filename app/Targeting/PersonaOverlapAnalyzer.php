<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Enums\WarningCode;
use App\Enums\WarningSeverity;

/**
 * Flags pairs of personas whose targeting is so similar that they would compete for the same people.
 */
final class PersonaOverlapAnalyzer
{
    /**
     * @param  list<array<string, mixed>>  $personas  spec personas (with meta/google blocks)
     */
    public function analyze(array $personas, WarningBag $warnings): void
    {
        $threshold = (float) config('felt.overlap_threshold');
        $positive = array_values(array_filter($personas, static fn (array $p): bool => ! $p['is_negative'] && $p['meta'] !== null));

        for ($i = 0; $i < count($positive); $i++) {
            for ($j = $i + 1; $j < count($positive); $j++) {
                $score = $this->score($positive[$i], $positive[$j]);
                if ($score >= $threshold) {
                    $warnings->add(
                        WarningCode::PersonaOverlap,
                        WarningSeverity::Warning,
                        sprintf(
                            '"%s" and "%s" overlap by %d%% (interests, keywords and age). Run them in one ad set, or exclude one audience from the other.',
                            $positive[$i]['name'],
                            $positive[$j]['name'],
                            (int) round($score * 100),
                        ),
                        null,
                        (string) $positive[$i]['id'],
                        ['other_persona_id' => $positive[$j]['id'], 'score' => round($score, 2)],
                    );
                }
            }
        }
    }

    /**
     * Weighted overlap: 50% Meta interests/behaviors, 30% keywords, 20% age range.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public function score(array $a, array $b): float
    {
        $ids = static fn (array $p): array => array_merge(
            array_column($p['meta']['interests'], 'id'),
            array_column($p['meta']['behaviors'], 'id'),
        );
        $keywords = static fn (array $p): array => $p['google'] !== null ? array_column($p['google']['keywords'], 'text') : [];

        $metaOverlap = self::jaccard($ids($a), $ids($b));
        $keywordOverlap = self::jaccard($keywords($a), $keywords($b));

        $from = max($a['meta']['age_min'], $b['meta']['age_min']);
        $to = min($a['meta']['age_max'], $b['meta']['age_max']);
        $span = max($a['meta']['age_max'], $b['meta']['age_max']) - min($a['meta']['age_min'], $b['meta']['age_min']);
        $ageOverlap = $span > 0 ? max(0, $to - $from) / $span : 1.0;

        return 0.5 * $metaOverlap + 0.3 * $keywordOverlap + 0.2 * $ageOverlap;
    }

    /**
     * @param  list<mixed>  $a
     * @param  list<mixed>  $b
     */
    public static function jaccard(array $a, array $b): float
    {
        $a = array_unique(array_map('strval', $a));
        $b = array_unique(array_map('strval', $b));
        $union = count(array_unique(array_merge($a, $b)));

        return $union === 0 ? 0.0 : count(array_intersect($a, $b)) / $union;
    }
}
