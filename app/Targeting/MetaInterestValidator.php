<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Data\TargetingOption;

/**
 * Hard rule: every Meta interest or behavior in a spec must exist in the Marketing API.
 *
 * Each suggested term is looked up with the targeting search. An exact name match is kept,
 * otherwise the closest real option above a similarity threshold replaces it, otherwise the
 * term is dropped. Sensitive options are excluded even if they exist.
 *
 * @phpstan-type ValidatedOption array{id: string, name: string, validated: true, source_term: string, match: string, path: list<string>, audience_size_lower_bound: int|null, audience_size_upper_bound: int|null}
 */
final class MetaInterestValidator
{
    public const MIN_SIMILARITY = 70.0;

    /** @var array<string, list<TargetingOption>> */
    private array $cache = [];

    public function __construct(
        private readonly MetaTargeting $targeting,
        private readonly SensitiveAttributeGuard $guard,
    ) {}

    /**
     * @param  list<string>  $terms
     * @param  'interests'|'behaviors'  $type
     * @return array{items: list<ValidatedOption>, events: list<array{term: string, outcome: string, replacement?: string, category?: string}>}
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
                $events[] = ['term' => $term, 'outcome' => 'sensitive', 'category' => $category];

                continue;
            }

            [$option, $match] = $this->bestMatch($term, $type);
            if ($option === null) {
                $events[] = ['term' => $term, 'outcome' => 'dropped'];

                continue;
            }

            $category = $this->guard->check($option->name, $option->path);
            if ($category !== null) {
                $events[] = ['term' => $term, 'outcome' => 'sensitive', 'category' => $category, 'replacement' => $option->name];

                continue;
            }

            if ($match === 'replaced') {
                $events[] = ['term' => $term, 'outcome' => 'replaced', 'replacement' => $option->name];
            }

            if (isset($seen[$option->id])) {
                continue;
            }
            $seen[$option->id] = true;

            $items[] = [
                'id' => $option->id,
                'name' => $option->name,
                'validated' => true,
                'source_term' => $term,
                'match' => $match,
                'path' => $option->path,
                'audience_size_lower_bound' => $option->audienceLower,
                'audience_size_upper_bound' => $option->audienceUpper,
            ];
        }

        return ['items' => $items, 'events' => $events];
    }

    /**
     * @param  'interests'|'behaviors'  $type
     * @return array{0: TargetingOption, 1: 'exact'|'replaced'}|array{0: null, 1: null}
     */
    private function bestMatch(string $term, string $type): array
    {
        $key = $type.':'.mb_strtolower($term);
        $options = $this->cache[$key] ??= $this->targeting->search($term, $type, 10);

        $needle = mb_strtolower($term);
        $best = null;
        $bestScore = 0.0;

        foreach ($options as $option) {
            if ($option->type !== $type) {
                continue;
            }
            $candidate = mb_strtolower($option->name);
            if ($candidate === $needle) {
                return [$option, 'exact'];
            }

            $score = self::similarity($needle, $candidate);
            if ($score > $bestScore) {
                $best = $option;
                $bestScore = $score;
            }
        }

        return $best !== null && $bestScore >= self::MIN_SIMILARITY ? [$best, 'replaced'] : [null, null];
    }

    /**
     * Lexical closeness of two option names, 0–100. Containment or a shared significant word
     * counts as close; otherwise character similarity has to be high on its own, so that
     * unrelated names that merely share letters ("students" / "restaurants") are not swapped.
     */
    public static function similarity(string $a, string $b): float
    {
        $a = mb_strtolower(trim($a));
        $b = mb_strtolower(trim($b));
        if ($a === $b) {
            return 100.0;
        }

        similar_text($a, $b, $percent);
        // Containment counts only for whole words ("tea" in "green tea", not "tee" in "teenagers").
        if ($a !== '' && $b !== '' && (self::containsWords($a, $b) || self::containsWords($b, $a))) {
            return max($percent, 80.0);
        }

        $words = static fn (string $s): array => array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            static fn (string $w): bool => mb_strlen($w) >= 4,
        );
        if (array_intersect($words($a), $words($b)) !== []) {
            return max($percent, 75.0);
        }

        return $percent;
    }

    private static function containsWords(string $haystack, string $needle): bool
    {
        return preg_match('/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u', $haystack) === 1;
    }

    /**
     * Throws if any interest-like entry of a Meta block is not validated. Called before a spec is stored.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function assertAllValidated(array $meta): void
    {
        $lists = [
            $meta['interests'] ?? [],
            $meta['behaviors'] ?? [],
            $meta['exclusions']['interests'] ?? [],
            $meta['exclusions']['behaviors'] ?? [],
        ];

        foreach ($lists as $list) {
            foreach ((array) $list as $item) {
                if (! is_array($item) || ($item['validated'] ?? false) !== true || empty($item['id'])) {
                    throw new UnvalidatedInterestException('Refusing to output a Meta interest or behavior that was not validated against the Marketing API.');
                }
            }
        }
    }
}
