<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Targeting\Blocks\GoogleBlock;
use App\Targeting\Blocks\MetaBlock;

/**
 * Flags pairs of personas whose targeting is so similar that they would compete for the same people.
 *
 * @phpstan-type TargetedPersona array{id: string, name: string, meta: MetaBlock, google: GoogleBlock}
 */
final class PersonaOverlapAnalyzer
{
    /**
     * @param  list<TargetedPersona>  $personas  the positive personas
     */
    public function analyze(array $personas, WarningBag $warnings): void
    {
        $threshold = config()->float('felt.overlap_threshold');

        for ($i = 0; $i < count($personas); $i++) {
            for ($j = $i + 1; $j < count($personas); $j++) {
                $score = $this->score($personas[$i], $personas[$j]);
                if ($score >= $threshold) {
                    $warnings->add(
                        WarningCode::PersonaOverlap,
                        WarningSeverity::Warning,
                        sprintf(
                            '"%s" and "%s" overlap by %d%% (interests, keywords and age). Run them in one ad set, or exclude one audience from the other.',
                            $personas[$i]['name'],
                            $personas[$j]['name'],
                            (int) round($score * 100),
                        ),
                        null,
                        $personas[$i]['id'],
                        ['other_persona_id' => $personas[$j]['id'], 'score' => round($score, 2)],
                    );
                }
            }
        }
    }

    /**
     * Weighted overlap: 50% Meta interests/behaviors, 30% keywords, 20% age range.
     *
     * @param  TargetedPersona  $a
     * @param  TargetedPersona  $b
     */
    public function score(array $a, array $b): float
    {
        $ids = static fn (array $p): array => array_merge(
            array_column($p['meta']->interests, 'id'),
            array_column($p['meta']->behaviors, 'id'),
        );
        $keywords = static fn (array $p): array => array_column($p['google']->keywords, 'text');

        $metaOverlap = self::jaccard($ids($a), $ids($b));
        $keywordOverlap = self::jaccard($keywords($a), $keywords($b));

        $from = max($a['meta']->ageMin, $b['meta']->ageMin);
        $to = min($a['meta']->ageMax, $b['meta']->ageMax);
        $span = max($a['meta']->ageMax, $b['meta']->ageMax) - min($a['meta']->ageMin, $b['meta']->ageMin);
        $ageOverlap = $span > 0 ? max(0, $to - $from) / $span : 1.0;

        return 0.5 * $metaOverlap + 0.3 * $keywordOverlap + 0.2 * $ageOverlap;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    public static function jaccard(array $a, array $b): float
    {
        $a = array_unique($a);
        $b = array_unique($b);
        $union = count(array_unique(array_merge($a, $b)));

        return $union === 0 ? 0.0 : count(array_intersect($a, $b)) / $union;
    }
}
