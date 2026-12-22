<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Data\TikTokOption;

/**
 * Hard rule, as for Meta and LinkedIn: every TikTok interest and behaviour in a spec must exist in the
 * Marketing API.
 *
 * Interest and action categories are matched against their full lists. An exact name is kept, otherwise the
 * closest real category above MetaInterestValidator::MIN_SIMILARITY replaces it, otherwise the term is
 * dropped. Sensitive categories ("Religion & Spirituality", …) are excluded even if they exist.
 *
 * @phpstan-type ValidatedOption array{id: string, name: string, type: string, validated: true, source_term: string, match: string}
 */
final class TikTokOptionValidator
{
    /** Option types the validator matches: interests and the two behaviour scenes. */
    public const TYPES = ['interest', 'video_interaction', 'creator_interaction'];

    /** @var array<string, list<TikTokOption>> */
    private array $cache = [];

    public function __construct(
        private readonly TikTokTargeting $targeting,
        private readonly SensitiveAttributeGuard $guard,
    ) {}

    /**
     * @param  list<string>  $terms
     * @return array{items: list<ValidatedOption>, events: list<array{term: string, type: string, outcome: string, replacement?: string, category?: string}>}
     */
    public function validate(array $terms, string $type): array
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
                $events[] = ['term' => $term, 'type' => $type, 'outcome' => 'sensitive', 'category' => $category];

                continue;
            }

            $found = $this->bestMatch($term, $type);
            if ($found === null) {
                $events[] = ['term' => $term, 'type' => $type, 'outcome' => 'dropped'];

                continue;
            }
            [$option, $match] = $found;

            $category = $this->guard->check($option->name);
            if ($category !== null) {
                $events[] = ['term' => $term, 'type' => $type, 'outcome' => 'sensitive', 'category' => $category, 'replacement' => $option->name];

                continue;
            }

            if ($match === 'replaced') {
                $events[] = ['term' => $term, 'type' => $type, 'outcome' => 'replaced', 'replacement' => $option->name];
            }

            if (isset($seen[$option->id])) {
                continue;
            }
            $seen[$option->id] = true;

            $items[] = self::item($option, $term, $match);
        }

        return ['items' => $items, 'events' => $events];
    }

    /**
     * @param  'exact'|'replaced'  $match
     * @return ValidatedOption
     */
    public static function item(TikTokOption $option, string $term, string $match): array
    {
        return [
            'id' => $option->id,
            'name' => $option->name,
            'type' => $option->type,
            'validated' => true,
            'source_term' => $term,
            'match' => $match,
        ];
    }

    /**
     * @return array{0: TikTokOption, 1: 'exact'|'replaced'}|null
     */
    private function bestMatch(string $term, string $type): ?array
    {
        $candidates = $this->cache[$type] ??= $type === 'interest'
            ? $this->targeting->interestCategories()
            : $this->targeting->actionCategories($type);

        $needle = mb_strtolower($term);
        $best = null;
        $bestScore = 0.0;

        foreach ($candidates as $option) {
            $candidate = mb_strtolower($option->name);
            if ($candidate === $needle) {
                return [$option, 'exact'];
            }

            $score = MetaInterestValidator::similarity($needle, $candidate);
            if ($score > $bestScore) {
                $best = $option;
                $bestScore = $score;
            }
        }

        return $best !== null && $bestScore >= MetaInterestValidator::MIN_SIMILARITY ? [$best, 'replaced'] : null;
    }

    /**
     * Throws if any option of a TikTok block is not validated. Called before a spec is stored.
     *
     * @param  array<string, mixed>  $tiktok
     */
    public static function assertAllValidated(array $tiktok): void
    {
        $lists = [
            $tiktok['locations'] ?? [],
            $tiktok['languages'] ?? [],
            $tiktok['interests'] ?? [],
            is_array($tiktok['video_interactions'] ?? null) ? ($tiktok['video_interactions']['categories'] ?? []) : [],
            is_array($tiktok['creator_interactions'] ?? null) ? ($tiktok['creator_interactions']['categories'] ?? []) : [],
        ];
        foreach ($lists as $list) {
            foreach ((array) $list as $item) {
                if (! is_array($item) || ($item['validated'] ?? false) !== true || empty($item['id'])) {
                    throw new UnvalidatedInterestException('Refusing to output a TikTok targeting option that was not validated against the Marketing API.');
                }
            }
        }
    }
}
