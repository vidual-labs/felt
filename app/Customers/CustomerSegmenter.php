<?php

declare(strict_types=1);

namespace App\Customers;

/**
 * Finds groups of similar customers with k-means, locally and deterministically. Segments are described
 * only by what sets them apart, with every described value backed by at least
 * {@see CustomerAggregator::MIN_GROUP} customers. Segments that are too small are left out.
 *
 * persona_id and coverage (matched, new_persona or not_covered) are filled in by the PersonaRefiner.
 *
 * @phpstan-type Segment array{index: int, name: string, size: int, share: int|float, traits: list<string>, profile: list<array<string, string|int|float>>, persona_id: string|null, coverage: string|null}
 */
final class CustomerSegmenter
{
    public const MIN_ROWS = 50;

    private const MAX_K = 5;

    private const SAMPLE = 600;

    /** Features need at least this share of known values to be used. */
    private const MIN_FILL = 0.5;

    private const TOP_CATEGORIES = 6;

    private int $seed = 42;

    /**
     * @param  list<array<string, string|int|float|null>>  $records
     * @return list<Segment>
     */
    public function segment(array $records): array
    {
        return $this->analyse($records)['segments'];
    }

    /**
     * Segments plus the model that assigns further customers to them: the feature scaling and one centroid
     * per kept segment, each the mean of at least {@see CustomerAggregator::MIN_GROUP} * 2 customers.
     *
     * @param  list<array<string, string|int|float|null>>  $records
     * @return array{segments: list<Segment>, model: SegmentModel|null}
     */
    public function analyse(array $records): array
    {
        $none = ['segments' => [], 'model' => null];
        $n = count($records);
        if ($n < self::MIN_ROWS) {
            return $none;
        }

        [$vectors, $features, $stats] = $this->vectorize($records);
        if (count($features['numeric']) + count($features['categorical']) < 2) {
            return $none;
        }

        $this->seed = 42;
        $best = null;
        $bestScore = -INF;
        $maxK = min(self::MAX_K, intdiv($n, 25));
        for ($k = 2; $k <= $maxK; $k++) {
            $assignment = $this->kmeans($vectors, $k);
            $score = $this->silhouette($vectors, $assignment);
            if ($score > $bestScore + 0.01) {
                $best = $assignment;
                $bestScore = $score;
            }
        }
        if ($best === null || $bestScore < 0.05) {
            return $none; // no real structure: one homogeneous customer base
        }

        $minSize = max(2 * CustomerAggregator::MIN_GROUP, (int) ceil($n * 0.05));
        $groups = [];
        foreach ($best as $i => $cluster) {
            $groups[$cluster][] = $i;
        }
        usort($groups, static fn (array $a, array $b): int => count($b) <=> count($a));

        $segments = [];
        $centroids = [];
        foreach ($groups as $indices) {
            if (count($indices) < $minSize) {
                continue;
            }
            $members = array_map(static fn (int $i): array => $records[$i], $indices);
            $centroids[] = $this->mean(array_map(static fn (int $i): array => $vectors[$i], $indices));
            $segments[] = $this->describe($members, $records, $features, count($segments));
        }

        if (count($segments) < 2) {
            return $none;
        }

        return ['segments' => $segments, 'model' => new SegmentModel($stats, $features['categorical'], $centroids)];
    }

    /**
     * The index of the nearest segment of the model for one customer record.
     *
     * @param  array<string, string|int|float|null>  $record
     */
    public function assign(SegmentModel $model, array $record): int
    {
        $vector = $this->vector($record, $model->numeric, $model->categorical);
        $nearest = 0;
        $nearestDistance = INF;
        foreach ($model->centroids as $index => $centroid) {
            $d = $this->distance($vector, $centroid);
            if ($d < $nearestDistance) {
                $nearest = $index;
                $nearestDistance = $d;
            }
        }

        return $nearest;
    }

    /**
     * @param  list<list<float>>  $vectors
     * @return list<float>
     */
    private function mean(array $vectors): array
    {
        $mean = array_fill(0, count($vectors[0]), 0.0);
        foreach ($vectors as $vector) {
            foreach ($vector as $d => $value) {
                $mean[$d] += $value / count($vectors);
            }
        }

        return array_values(array_map(static fn (float $v): float => round($v, 6), $mean));
    }

    /**
     * @param  list<array<string, string|int|float|null>>  $records
     * @return array{0: list<list<float>>, 1: array{numeric: list<string>, categorical: array<string, list<string>>}, 2: array<string, array{0: float, 1: float}>}
     */
    private function vectorize(array $records): array
    {
        $n = count($records);
        $numeric = [];
        /** @var array<string, array{0: float, 1: float}> $stats */
        $stats = [];
        foreach (['age', 'revenue', 'orders', 'tenure_months', 'recency_months'] as $key) {
            $values = array_values(array_filter(array_column($records, $key), static fn (mixed $v): bool => is_int($v) || is_float($v)));
            if (count($values) / $n < self::MIN_FILL) {
                continue;
            }
            // Money and counts are skewed: compare them on a log scale.
            $values = array_map(fn (int|float $v): float => $this->scale($key, (float) $v), $values);
            $mean = array_sum($values) / count($values);
            $sd = sqrt(array_sum(array_map(static fn (float $v): float => ($v - $mean) ** 2, $values)) / count($values));
            if ($sd < 1e-9) {
                continue;
            }
            $numeric[] = $key;
            $stats[$key] = [$mean, $sd];
        }

        $categorical = [];
        foreach (['gender', 'country', 'postal_region', 'industry', 'company_size', 'job_title', 'product', 'channel'] as $key) {
            $values = array_values(array_filter(array_column($records, $key), 'is_string'));
            if (count($values) / $n < self::MIN_FILL) {
                continue;
            }
            $counts = array_count_values(array_map('mb_strtolower', $values));
            arsort($counts);
            $top = array_keys(array_filter($counts, static fn (int $c): bool => $c >= CustomerAggregator::MIN_GROUP));
            $top = array_map('strval', array_slice($top, 0, self::TOP_CATEGORIES));
            if (count($top) >= 2) {
                $categorical[$key] = $top;
            }
        }

        $vectors = array_map(fn (array $record): array => $this->vector($record, $stats, $categorical), $records);

        return [$vectors, ['numeric' => $numeric, 'categorical' => $categorical], $stats];
    }

    /**
     * @param  array<string, string|int|float|null>  $record
     * @param  array<string, array{0: float, 1: float}>  $stats  numeric feature => [mean, standard deviation]
     * @param  array<string, list<string>>  $categorical  categorical feature => top values (lower case)
     * @return list<float>
     */
    private function vector(array $record, array $stats, array $categorical): array
    {
        $v = [];
        foreach ($stats as $key => [$mean, $sd]) {
            $v[] = isset($record[$key]) && ! is_string($record[$key]) ? ($this->scale($key, (float) $record[$key]) - $mean) / $sd : 0.0;
        }
        foreach ($categorical as $key => $top) {
            $value = isset($record[$key]) ? mb_strtolower((string) $record[$key]) : null;
            foreach ($top as $option) {
                $v[] = $value === $option ? 0.8 : 0.0;
            }
        }

        return $v;
    }

    private function scale(string $key, float $value): float
    {
        return in_array($key, ['revenue', 'orders'], true) ? log1p(max(0.0, $value)) : $value;
    }

    /**
     * k-means++ with a fixed seed, so the same file always gives the same segments.
     *
     * @param  list<list<float>>  $vectors
     * @return list<int>
     */
    private function kmeans(array $vectors, int $k): array
    {
        $n = count($vectors);
        $centroids = [$vectors[$this->random($n)]];
        while (count($centroids) < $k) {
            $distances = array_map(fn (array $v): float => min(array_map(fn (array $c): float => $this->distance($v, $c), $centroids)), $vectors);
            $sum = array_sum($distances);
            if ($sum <= 0) {
                break;
            }
            $target = $this->random(1_000_000) / 1_000_000 * $sum;
            $acc = 0.0;
            foreach ($distances as $i => $d) {
                $acc += $d;
                if ($acc >= $target) {
                    $centroids[] = $vectors[$i];
                    break;
                }
            }
        }

        $assignment = array_fill(0, $n, 0);
        for ($iteration = 0; $iteration < 50; $iteration++) {
            $changed = false;
            foreach ($vectors as $i => $v) {
                $nearest = 0;
                $nearestDistance = INF;
                foreach ($centroids as $c => $centroid) {
                    $d = $this->distance($v, $centroid);
                    if ($d < $nearestDistance) {
                        $nearest = $c;
                        $nearestDistance = $d;
                    }
                }
                if ($assignment[$i] !== $nearest) {
                    $assignment[$i] = $nearest;
                    $changed = true;
                }
            }
            if (! $changed && $iteration > 0) {
                break;
            }
            foreach (array_keys($centroids) as $c) {
                $members = array_keys($assignment, $c, true);
                if ($members === []) {
                    continue;
                }
                $dims = count($vectors[0]);
                $mean = array_fill(0, $dims, 0.0);
                foreach ($members as $i) {
                    foreach ($vectors[$i] as $d => $value) {
                        $mean[$d] += $value / count($members);
                    }
                }
                $centroids[$c] = $mean;
            }
        }

        return array_values($assignment);
    }

    /**
     * Mean silhouette on a deterministic sample: how much closer customers are to their own segment
     * than to the next one (-1..1).
     *
     * @param  list<list<float>>  $vectors
     * @param  list<int>  $assignment
     */
    private function silhouette(array $vectors, array $assignment): float
    {
        $indices = array_keys($vectors);
        if (count($indices) > self::SAMPLE) {
            $step = count($indices) / self::SAMPLE;
            $indices = array_map(static fn (int $i): int => (int) floor($i * $step), range(0, self::SAMPLE - 1));
        }

        $total = 0.0;
        foreach ($indices as $i) {
            $sums = [];
            $counts = [];
            foreach ($indices as $j) {
                if ($i === $j) {
                    continue;
                }
                $c = $assignment[$j];
                $sums[$c] = ($sums[$c] ?? 0.0) + sqrt($this->distance($vectors[$i], $vectors[$j]));
                $counts[$c] = ($counts[$c] ?? 0) + 1;
            }
            $own = $assignment[$i];
            if (! isset($counts[$own]) || count($counts) < 2) {
                continue;
            }
            $a = $sums[$own] / $counts[$own];
            $b = INF;
            foreach ($sums as $c => $sum) {
                if ($c !== $own) {
                    $b = min($b, $sum / $counts[$c]);
                }
            }
            $total += ($b - $a) / max($a, $b, 1e-9);
        }

        return $total / max(1, count($indices));
    }

    /**
     * @param  list<array<string, string|int|float|null>>  $members
     * @param  list<array<string, string|int|float|null>>  $all
     * @param  array{numeric: list<string>, categorical: array<string, list<string>>}  $features
     * @return Segment
     */
    private function describe(array $members, array $all, array $features, int $position): array
    {
        $size = count($members);
        $traits = [];
        $profile = [];

        foreach ($features['categorical'] as $key => $top) {
            $inSegment = array_count_values(array_map('mb_strtolower', array_values(array_filter(array_column($members, $key), 'is_string'))));
            $overall = array_count_values(array_map('mb_strtolower', array_values(array_filter(array_column($all, $key), 'is_string'))));
            arsort($inSegment);
            $value = (string) array_key_first($inSegment);
            $count = $inSegment[$value] ?? 0;
            if ($value === '' || $count < CustomerAggregator::MIN_GROUP || ! in_array($value, $top, true)) {
                continue;
            }
            $share = $count / $size;
            $lift = $share / max(1e-9, ($overall[$value] ?? 0) / count($all));
            $label = $this->spelling($members, $key, $value);
            $profile[] = ['field' => CustomerAggregator::CATEGORIES[$key], 'value' => $label, 'share' => round($share, 3), 'lift' => round($lift, 2)];
            if ($share >= 0.4 && $lift >= 1.3) {
                $traits[] = ['text' => sprintf('%s: %s (%d%%)', CustomerAggregator::CATEGORIES[$key], $label, (int) round($share * 100)), 'weight' => $lift * $share];
            }
        }

        foreach ($features['numeric'] as $key) {
            $values = array_values(array_filter(array_column($members, $key), static fn (mixed $v): bool => is_int($v) || is_float($v)));
            $overall = array_values(array_filter(array_column($all, $key), static fn (mixed $v): bool => is_int($v) || is_float($v)));
            if (count($values) < CustomerAggregator::MIN_GROUP) {
                continue;
            }
            sort($values);
            sort($overall);
            $median = CustomerAggregator::quantile($values, 0.5);
            $overallMedian = CustomerAggregator::quantile($overall, 0.5);
            [$label, $unit] = CustomerAggregator::NUMBERS[$key];
            $profile[] = ['field' => $label, 'value' => CustomerAggregator::formatNumber($median, $unit), 'median' => $median, 'overall_median' => $overallMedian];
            $ratio = $overallMedian > 0 ? $median / $overallMedian : 1.0;
            if ($ratio >= 1.4 || $ratio <= 0.7) {
                $traits[] = [
                    'text' => sprintf('%s %s (all customers: %s)', $label, CustomerAggregator::formatNumber($median, $unit), CustomerAggregator::formatNumber($overallMedian, $unit)),
                    'weight' => abs(log(max($ratio, 1e-9))),
                ];
            }
        }

        usort($traits, static fn (array $a, array $b): int => $b['weight'] <=> $a['weight']);
        $letter = chr(ord('A') + $position);

        return [
            'index' => $position,
            'name' => 'Segment '.$letter,
            'size' => $size,
            'share' => round($size / count($all), 3),
            'traits' => array_map(static fn (array $t): string => $t['text'], array_slice($traits, 0, 4)),
            'profile' => $profile,
            'persona_id' => null,
            'coverage' => null,
        ];
    }

    /** @param  list<array<string, string|int|float|null>>  $members */
    private function spelling(array $members, string $key, string $lower): string
    {
        $spellings = [];
        foreach (array_column($members, $key) as $value) {
            if (is_string($value) && mb_strtolower($value) === $lower) {
                $spellings[$value] = ($spellings[$value] ?? 0) + 1;
            }
        }
        arsort($spellings);
        $value = (string) array_key_first($spellings);

        return $key === 'postal_region' ? $value.'…' : $value;
    }

    /**
     * @param  list<float>  $a
     * @param  array<int, float>  $b
     */
    private function distance(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $i => $value) {
            $sum += ($value - $b[$i]) ** 2;
        }

        return $sum;
    }

    /** Small LCG so results do not depend on (or disturb) PHP's global random state. */
    private function random(int $max): int
    {
        $this->seed = ($this->seed * 1103515245 + 12345) % 2147483648;

        return $this->seed % max(1, $max);
    }
}
