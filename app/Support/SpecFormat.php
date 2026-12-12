<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Display helpers for targeting spec values, shared by the web views and the PDF report.
 */
final class SpecFormat
{
    public static function people(int|float|null $n): string
    {
        if ($n === null) {
            return '–';
        }

        return match (true) {
            $n >= 1_000_000 => rtrim(rtrim(number_format($n / 1_000_000, 1), '0'), '.').'M',
            $n >= 1_000 => rtrim(rtrim(number_format($n / 1_000, 1), '0'), '.').'k',
            default => (string) (int) $n,
        };
    }

    /**
     * @param  array<string, mixed>|null  $estimate
     */
    public static function reach(?array $estimate): string
    {
        if ($estimate === null || ($estimate['status'] ?? null) === 'unavailable') {
            return 'No estimate available';
        }

        return self::people($estimate['lower'] ?? null).' – '.self::people($estimate['upper'] ?? null).' people';
    }

    public static function reachStatus(?string $status): string
    {
        return match ($status) {
            'ok' => 'Reach OK',
            'too_small' => 'Audience too small',
            'too_broad' => 'Audience too broad',
            default => 'No estimate',
        };
    }

    public static function strategy(?string $value): string
    {
        return match ($value) {
            'advantage_plus_audience' => 'Advantage+ audience',
            'open' => 'Open targeting (broad)',
            'detailed' => 'Detailed targeting',
            default => '–',
        };
    }

    public static function money(float|int|null $amount, ?string $currency): string
    {
        if ($amount === null) {
            return '–';
        }

        return number_format((float) $amount, 2).' '.($currency ?? '');
    }

    public static function ageRange(string $range): string
    {
        // AGE_RANGE_25_34 → 25–34, AGE_RANGE_65_UP → 65+
        if (preg_match('/^AGE_RANGE_(\d+)_(\d+|UP)$/', $range, $m) === 1) {
            return $m[2] === 'UP' ? $m[1].'+' : $m[1].'–'.$m[2];
        }

        return $range;
    }

    public static function enumLabel(string $value): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $value)));
    }

    /**
     * Keyword in Google Ads match-type syntax: [exact], "phrase", broad.
     *
     * @param  array{text: string, match_type?: string|null}  $keyword
     */
    public static function googleKeyword(array $keyword): string
    {
        return match (strtoupper((string) ($keyword['match_type'] ?? 'BROAD'))) {
            'EXACT' => '['.$keyword['text'].']',
            'PHRASE' => '"'.$keyword['text'].'"',
            default => $keyword['text'],
        };
    }
}
