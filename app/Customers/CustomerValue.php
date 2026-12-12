<?php

declare(strict_types=1);

namespace App\Customers;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Parses the loose values found in CSV exports from shops, CRMs and spreadsheets (German and English).
 */
final class CustomerValue
{
    /** "1.234,56 €", "1,234.56", "1234", "12 %" → float. */
    public static function number(string $value): ?float
    {
        $v = preg_replace('/[^\d,.\-]/u', '', trim($value)) ?? '';
        if ($v === '' || $v === '-' || ! preg_match('/\d/', $v)) {
            return null;
        }

        $comma = strrpos($v, ',');
        $dot = strrpos($v, '.');
        if ($comma !== false && $dot !== false) {
            // The later separator is the decimal separator.
            $v = $comma > $dot ? str_replace(['.', ','], ['', '.'], $v) : str_replace(',', '', $v);
        } elseif ($comma !== false) {
            // "1,5" is decimal; "1,234" (exactly three digits after one comma) is a thousands separator.
            $v = preg_match('/^-?\d{1,3}(,\d{3})+$/', $v) ? str_replace(',', '', $v) : str_replace(',', '.', $v);
        } elseif ($dot !== false && preg_match('/^-?\d{1,3}(\.\d{3}){2,}$/', $v)) {
            $v = str_replace('.', '', $v);
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /** Dates as "31.12.2024", "2024-12-31", "12/31/2024", "2024" (year only → 1 July). */
    public static function date(string $value): ?CarbonImmutable
    {
        $v = trim($value);
        if ($v === '') {
            return null;
        }
        if (preg_match('/^(19|20)\d{2}$/', $v)) {
            return CarbonImmutable::create((int) $v, 7, 1);
        }

        foreach (['!d.m.Y', '!d.m.y', '!Y-m-d', '!Y-m-d H:i:s', '!Y-m-d\TH:i:sP', '!Y-m-d\TH:i:s', '!d/m/Y', '!m/d/Y', '!d.m.Y H:i', '!Y/m/d'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $v);
            } catch (Throwable) {
                continue;
            }
            if ($date !== null && $date->year >= 1900 && $date->year <= 2100) {
                return $date;
            }
        }

        return null;
    }

    public static function ageFromBirth(string $value, CarbonImmutable $today): ?int
    {
        $date = self::date($value);
        if ($date === null) {
            return null;
        }
        $age = (int) $date->diffInYears($today);

        return $age >= 14 && $age <= 110 ? $age : null;
    }

    public static function age(string $value): ?int
    {
        $n = self::number($value);
        if ($n === null) {
            return null;
        }
        $age = (int) round($n);

        return $age >= 14 && $age <= 110 ? $age : null;
    }

    /** Male / female / diverse, from codes, words and salutations. */
    public static function gender(string $value): ?string
    {
        $v = mb_strtolower(trim($value));

        return match (true) {
            $v === '' => null,
            in_array($v, ['m', 'male', 'mann', 'männlich', 'maennlich', 'herr', 'hr.', 'hr', 'mr', 'mr.'], true) => 'male',
            in_array($v, ['w', 'f', 'female', 'frau', 'weiblich', 'fr.', 'fr', 'mrs', 'mrs.', 'ms', 'ms.'], true) => 'female',
            in_array($v, ['d', 'x', 'divers', 'diverse', 'non-binary', 'nonbinary', 'nicht-binär'], true) => 'diverse',
            default => null,
        };
    }

    /** First two digits of a postal code ("80331" → "80"), the usual regional grouping in DACH. */
    public static function postalRegion(string $value): ?string
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';

        return strlen($digits) >= 4 && strlen($digits) <= 5 ? substr($digits, 0, 2) : null;
    }

    /** Free text for grouping: trimmed, single spaces, at most 80 characters. */
    public static function category(string $value): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        if ($v === '' || in_array(mb_strtolower($v), ['-', 'n/a', 'na', 'null', 'none', 'unbekannt', 'unknown', 'k.a.', 'keine angabe'], true)) {
            return null;
        }

        return mb_substr($v, 0, 80);
    }

    public static function companySizeBand(float $employees): string
    {
        return match (true) {
            $employees < 10 => '1–9 employees',
            $employees < 50 => '10–49 employees',
            $employees < 250 => '50–249 employees',
            $employees < 1000 => '250–999 employees',
            default => '1,000+ employees',
        };
    }

    public static function ageBand(int $age): string
    {
        return match (true) {
            $age < 18 => 'under 18',
            $age < 25 => '18–24',
            $age < 35 => '25–34',
            $age < 45 => '35–44',
            $age < 55 => '45–54',
            $age < 65 => '55–64',
            default => '65+',
        };
    }
}
