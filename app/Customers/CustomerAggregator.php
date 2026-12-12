<?php

declare(strict_types=1);

namespace App\Customers;

use App\Enums\CustomerField;
use Carbon\CarbonImmutable;

/**
 * Turns mapped CSV rows into aggregates that describe the customer base without describing any
 * customer: every group shown has at least {@see MIN_GROUP} members, smaller groups are merged into
 * "other", and statistics are only computed over at least {@see MIN_GROUP} values.
 */
final class CustomerAggregator
{
    public const MIN_GROUP = 5;

    public const MIN_ROWS = 20;

    private const MAX_BUCKETS = 10;

    /** Derived record keys that are categories, with their display label. */
    public const CATEGORIES = [
        'age_band' => 'Age group',
        'gender' => 'Gender',
        'postal_region' => 'Postal region',
        'city' => 'City',
        'country' => 'Country',
        'industry' => 'Industry',
        'company_size' => 'Company size',
        'job_title' => 'Job title / role',
        'product' => 'Product / category',
        'channel' => 'Acquisition channel',
    ];

    /** Derived record keys that are numbers: label and unit. */
    public const NUMBERS = [
        'age' => ['Age', 'years'],
        'revenue' => ['Revenue per customer', 'currency'],
        'orders' => ['Orders per customer', 'orders'],
        'tenure_months' => ['Customer for', 'months'],
        'recency_months' => ['Since last purchase', 'months'],
    ];

    /**
     * One normalised record per row, holding only mapped profile fields.
     *
     * @param  list<list<string>>  $rows
     * @param  array<int, CustomerField>  $mapping  column index => field
     * @return list<array<string, string|int|float|null>>
     */
    public static function records(array $rows, array $mapping, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now();
        $records = [];

        foreach ($rows as $row) {
            $r = [];
            foreach ($mapping as $index => $field) {
                $raw = trim($row[$index] ?? '');
                if ($raw === '') {
                    continue;
                }
                match ($field) {
                    CustomerField::Age => $r['age'] = CustomerValue::age($raw),
                    CustomerField::BirthDate => $r['age'] = CustomerValue::ageFromBirth($raw, $today),
                    CustomerField::Gender => $r['gender'] = CustomerValue::gender($raw),
                    CustomerField::PostalCode => $r['postal_region'] = CustomerValue::postalRegion($raw),
                    CustomerField::City => $r['city'] = CustomerValue::category($raw),
                    CustomerField::Country => $r['country'] = CustomerValue::category($raw),
                    CustomerField::Industry => $r['industry'] = CustomerValue::category($raw),
                    CustomerField::CompanySize => $r['company_size'] = ($n = CustomerValue::number($raw)) !== null && ! preg_match('/[a-z]{3,}/i', $raw)
                        ? CustomerValue::companySizeBand($n)
                        : CustomerValue::category($raw),
                    CustomerField::JobTitle => $r['job_title'] = CustomerValue::category($raw),
                    CustomerField::Revenue => $r['revenue'] = ($n = CustomerValue::number($raw)) !== null && $n >= 0 ? $n : null,
                    CustomerField::Orders => $r['orders'] = ($n = CustomerValue::number($raw)) !== null && $n >= 0 ? (int) round($n) : null,
                    CustomerField::FirstPurchase => $r['tenure_months'] = self::monthsSince($raw, $today),
                    CustomerField::LastPurchase => $r['recency_months'] = self::monthsSince($raw, $today),
                    CustomerField::Product => $r['product'] = CustomerValue::category($raw),
                    CustomerField::Channel => $r['channel'] = CustomerValue::category($raw),
                    CustomerField::Ignore => null,
                };
            }
            if (isset($r['age'])) {
                $r['age_band'] = CustomerValue::ageBand((int) $r['age']);
            }
            $records[] = array_filter($r, static fn (mixed $v): bool => $v !== null);
        }

        return $records;
    }

    /**
     * @param  list<array<string, string|int|float|null>>  $records
     * @return array{rows: int, fields: list<array<string, mixed>>, highlights: list<string>}
     */
    public static function aggregate(array $records): array
    {
        $total = count($records);
        $fields = [];

        foreach (self::CATEGORIES as $key => $label) {
            $values = array_values(array_filter(array_column($records, $key), static fn (mixed $v): bool => is_string($v) && $v !== ''));
            if (count($values) < self::MIN_GROUP) {
                continue;
            }
            if ($key === 'postal_region') {
                $values = array_map(static fn (string $v): string => $v.'…', $values);
            }
            [$buckets, $other] = self::distribution($values, $key === 'age_band');
            if ($buckets === []) {
                continue;
            }
            $fields[] = [
                'key' => $key,
                'label' => $label,
                'type' => 'distribution',
                'count' => count($values),
                'filled' => round(count($values) / max(1, $total), 3),
                'buckets' => $buckets,
                'other' => $other,
            ];
        }

        foreach (self::NUMBERS as $key => [$label, $unit]) {
            $values = array_values(array_filter(array_column($records, $key), static fn (mixed $v): bool => is_int($v) || is_float($v)));
            if (count($values) < self::MIN_GROUP) {
                continue;
            }
            sort($values);
            $fields[] = [
                'key' => $key,
                'label' => $label,
                'type' => 'number',
                'unit' => $unit,
                'count' => count($values),
                'filled' => round(count($values) / max(1, $total), 3),
                'median' => self::quantile($values, 0.5),
                'p25' => self::quantile($values, 0.25),
                'p75' => self::quantile($values, 0.75),
            ];
        }

        return ['rows' => $total, 'fields' => $fields, 'highlights' => self::highlights($records)];
    }

    /**
     * Plain-language summary for the confidential signal and the local model.
     *
     * @param  array<string, mixed>  $aggregates
     */
    public static function summary(array $aggregates): string
    {
        $lines = [sprintf('%d customers in the client\'s customer data.', (int) ($aggregates['rows'] ?? 0))];
        foreach ((array) ($aggregates['fields'] ?? []) as $field) {
            $lines[] = self::describeField((array) $field);
        }
        foreach ((array) ($aggregates['highlights'] ?? []) as $highlight) {
            $lines[] = (string) $highlight;
        }

        return implode("\n", array_filter($lines));
    }

    /** @param  array<string, mixed>  $field */
    public static function describeField(array $field): string
    {
        if (($field['type'] ?? '') === 'number') {
            return sprintf(
                '%s: median %s (middle half %s–%s), known for %d%%.',
                $field['label'],
                self::formatNumber((float) $field['median'], (string) $field['unit']),
                self::formatNumber((float) $field['p25'], (string) $field['unit']),
                self::formatNumber((float) $field['p75'], (string) $field['unit']),
                (int) round((float) $field['filled'] * 100),
            );
        }

        $parts = array_map(
            static fn (array $b): string => sprintf('%s %d%%', $b['value'], (int) round($b['share'] * 100)),
            array_slice((array) $field['buckets'], 0, 6),
        );

        return sprintf('%s: %s (known for %d%%).', $field['label'], implode(', ', $parts), (int) round((float) $field['filled'] * 100));
    }

    public static function formatNumber(float $value, string $unit): string
    {
        return match ($unit) {
            'currency' => number_format($value, $value < 100 ? 2 : 0, ',', '.'),
            'months' => number_format($value, 0).' months',
            'years' => number_format($value, 0).' years',
            default => number_format($value, $value === floor($value) ? 0 : 1),
        };
    }

    /**
     * @param  list<string>  $values
     * @return array{0: list<array{value: string, count: int, share: float}>, 1: int}
     */
    private static function distribution(array $values, bool $keepOrder): array
    {
        // Group case-insensitively and show the most common spelling.
        $counts = [];
        $spellings = [];
        foreach ($values as $value) {
            $key = mb_strtolower($value);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $spellings[$key][$value] = ($spellings[$key][$value] ?? 0) + 1;
        }
        arsort($counts);

        $total = count($values);
        $buckets = [];
        $other = 0;
        foreach ($counts as $key => $count) {
            if ($count < self::MIN_GROUP || count($buckets) >= self::MAX_BUCKETS) {
                $other += $count;

                continue;
            }
            arsort($spellings[$key]);
            $buckets[] = ['value' => (string) array_key_first($spellings[$key]), 'count' => $count, 'share' => round($count / $total, 3)];
        }
        if ($keepOrder) {
            usort($buckets, static fn (array $a, array $b): int => strcmp($a['value'], $b['value']));
        }

        return [$buckets, $other];
    }

    /** @param  list<int|float>  $sorted */
    public static function quantile(array $sorted, float $q): float
    {
        $pos = ($q * (count($sorted) - 1));
        $low = (int) floor($pos);
        $high = (int) ceil($pos);

        return round((float) $sorted[$low] + ((float) $sorted[$high] - (float) $sorted[$low]) * ($pos - $low), 2);
    }

    /**
     * @param  list<array<string, string|int|float|null>>  $records
     * @return list<string>
     */
    private static function highlights(array $records): array
    {
        $highlights = [];

        $orders = array_values(array_filter(array_column($records, 'orders'), 'is_int'));
        if (count($orders) >= self::MIN_GROUP) {
            $repeat = count(array_filter($orders, static fn (int $o): bool => $o >= 2));
            $highlights[] = sprintf('%d%% of customers ordered more than once.', (int) round($repeat / count($orders) * 100));
        }

        $recency = array_values(array_filter(array_column($records, 'recency_months'), 'is_int'));
        if (count($recency) >= self::MIN_GROUP) {
            $active = count(array_filter($recency, static fn (int $m): bool => $m <= 12));
            $highlights[] = sprintf('%d%% bought within the last 12 months.', (int) round($active / count($recency) * 100));
        }

        return $highlights;
    }

    private static function monthsSince(string $raw, CarbonImmutable $today): ?int
    {
        $date = CustomerValue::date($raw);
        if ($date === null || $date->greaterThan($today)) {
            return null;
        }

        return (int) $date->diffInMonths($today);
    }
}
