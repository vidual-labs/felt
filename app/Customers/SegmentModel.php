<?php

declare(strict_types=1);

namespace App\Customers;

/**
 * What it takes to place a further customer in one of the stored segments: the scaling of the numeric
 * features, the top values of the categorical features and one centroid per kept segment (list index =
 * segment index). Centroids are means over whole segments, never single customers.
 */
final readonly class SegmentModel
{
    /**
     * @param  array<string, array{0: float, 1: float}>  $numeric  feature => [mean, standard deviation]
     * @param  array<string, list<string>>  $categorical  feature => top values (lower case)
     * @param  list<list<float>>  $centroids
     */
    public function __construct(
        public array $numeric,
        public array $categorical,
        public array $centroids,
    ) {}

    /**
     * @return array{numeric: array<string, array{0: float, 1: float}>, categorical: array<string, list<string>>, centroids: list<list<float>>}
     */
    public function toArray(): array
    {
        return ['numeric' => $this->numeric, 'categorical' => $this->categorical, 'centroids' => $this->centroids];
    }

    /**
     * @param  array<mixed>|null  $data
     */
    public static function fromArray(?array $data): ?self
    {
        if (! is_array($data['numeric'] ?? null) || ! is_array($data['categorical'] ?? null) || ! is_array($data['centroids'] ?? null) || $data['centroids'] === []) {
            return null;
        }

        $numeric = [];
        foreach ($data['numeric'] as $key => $pair) {
            if (is_array($pair) && count($pair) === 2) {
                $numeric[(string) $key] = [(float) $pair[0], (float) $pair[1]];
            }
        }
        $categorical = [];
        foreach ($data['categorical'] as $key => $values) {
            $categorical[(string) $key] = array_values(array_map('strval', (array) $values));
        }
        $centroids = array_values(array_map(
            static fn (mixed $c): array => array_values(array_map('floatval', (array) $c)),
            $data['centroids'],
        ));

        return new self($numeric, $categorical, $centroids);
    }
}
