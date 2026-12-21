<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Platform;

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

    /**
     * @param  array<string, mixed>|null  $count  a LinkedIn audience_count block
     */
    public static function audienceCount(?array $count): string
    {
        $total = $count['total'] ?? null;

        return is_int($total) ? self::people($total).' members' : 'No count available';
    }

    public static function audienceStatus(?string $status): string
    {
        return match ($status) {
            'ok' => 'Audience OK',
            'too_small' => 'Audience too small',
            'too_broad' => 'Audience too broad',
            default => 'No count',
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
        // Google: AGE_RANGE_25_34 → 25–34, AGE_RANGE_65_UP → 65+; TikTok: AGE_25_34 → 25–34, AGE_55_100 → 55+
        if (preg_match('/^AGE_(?:RANGE_)?(\d+)_(\d+|UP)$/', $range, $m) === 1) {
            return $m[2] === 'UP' || $m[2] === '100' ? $m[1].'+' : $m[1].'–'.$m[2];
        }

        return $range;
    }

    /** TikTok gender: GENDER_UNLIMITED → All, GENDER_FEMALE → Women. */
    public static function tikTokGender(?string $gender): string
    {
        return match ($gender) {
            'GENDER_MALE' => 'Men',
            'GENDER_FEMALE' => 'Women',
            default => 'All',
        };
    }

    public static function enumLabel(string $value): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $value)));
    }

    /**
     * One side of a value change from SpecDiffer, for display.
     */
    public static function diffValue(string $field, mixed $value): string
    {
        if ($value === null) {
            return '–';
        }
        if (is_bool($value)) {
            return match ($field) {
                'included' => $value ? 'Included' : 'Not included',
                'audience_expansion', 'targeting_expansion' => $value ? 'On' : 'Off',
                default => $value ? 'Yes' : 'No',
            };
        }
        if (is_array($value)) {
            return match ($field) {
                'reach_estimate', 'audience_size' => self::reachStatus(is_string($value['status'] ?? null) ? $value['status'] : null).' · '.self::reach($value),
                'age' => ($value['min'] ?? '?').'–'.($value['max'] ?? '?').(($value['max'] ?? 0) >= 65 ? '+' : ''),
                'genders' => $value === [] ? 'All' : implode(', ', array_map(static fn (mixed $g): string => $g === 1 ? 'Men' : ($g === 2 ? 'Women' : (is_scalar($g) ? (string) $g : '?')), $value)),
                'evidence' => implode(' · ', array_map(static fn (mixed $n, int|string $level): string => (is_scalar($n) ? (string) $n : '0').' '.$level, $value, array_keys($value))),
                'audience_count' => self::audienceStatus(is_string($value['status'] ?? null) ? $value['status'] : null).' · '.self::audienceCount($value),
                'volume_summary' => is_numeric($value['total_monthly_searches'] ?? null)
                    ? self::people((int) $value['total_monthly_searches']).' searches/month'.(($value['status'] ?? null) === 'low' ? ' (low)' : '')
                    : '–',
                default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            };
        }
        if (! is_scalar($value)) {
            return '–';
        }

        return match ($field) {
            'gender' => self::tikTokGender((string) $value),
            'primary_platform' => Platform::tryFrom((string) $value)?->label() ?? self::enumLabel((string) $value),
            'audience_strategy' => self::strategy((string) $value),
            'placements' => $value === 'advantage_plus' ? 'Advantage+ placements' : 'Manual placements',
            'postal_codes' => $value.' postal codes',
            'headline', 'language' => (string) $value,
            default => self::enumLabel((string) $value),
        };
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
