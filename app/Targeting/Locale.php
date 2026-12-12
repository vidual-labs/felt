<?php

declare(strict_types=1);

namespace App\Targeting;

/**
 * Country and language lookups for Google Ads and Meta.
 */
final class Locale
{
    /** ISO 3166-1 numeric codes; Google geo target constant for a country = 2000 + numeric code. */
    private const COUNTRY_NUMERIC = [
        'DE' => 276, 'AT' => 40, 'CH' => 756, 'LI' => 438, 'LU' => 442, 'NL' => 528, 'BE' => 56,
        'FR' => 250, 'IT' => 380, 'ES' => 724, 'PT' => 620, 'PL' => 616, 'CZ' => 203, 'DK' => 208,
        'SE' => 752, 'NO' => 578, 'FI' => 246, 'IE' => 372, 'GB' => 826, 'US' => 840,
    ];

    public const COUNTRY_NAMES = [
        'DE' => 'Germany', 'AT' => 'Austria', 'CH' => 'Switzerland', 'LI' => 'Liechtenstein', 'LU' => 'Luxembourg',
        'NL' => 'Netherlands', 'BE' => 'Belgium', 'FR' => 'France', 'IT' => 'Italy', 'ES' => 'Spain', 'PT' => 'Portugal',
        'PL' => 'Poland', 'CZ' => 'Czechia', 'DK' => 'Denmark', 'SE' => 'Sweden', 'NO' => 'Norway', 'FI' => 'Finland',
        'IE' => 'Ireland', 'GB' => 'United Kingdom', 'US' => 'United States',
    ];

    /** Google Ads language constants. */
    private const GOOGLE_LANGUAGES = [
        'en' => 1000, 'de' => 1001, 'fr' => 1002, 'es' => 1003, 'it' => 1004, 'nl' => 1010, 'pt' => 1014, 'pl' => 1030,
    ];

    public const LANGUAGE_NAMES = [
        'de' => 'German', 'en' => 'English', 'fr' => 'French', 'it' => 'Italian', 'es' => 'Spanish',
        'nl' => 'Dutch', 'pt' => 'Portuguese', 'pl' => 'Polish',
    ];

    public static function googleGeoTargetId(string $country): ?int
    {
        $numeric = self::COUNTRY_NUMERIC[strtoupper($country)] ?? null;

        return $numeric === null ? null : 2000 + $numeric;
    }

    /**
     * @param  list<string>  $countries
     * @return list<int>
     */
    public static function googleGeoTargetIds(array $countries): array
    {
        return array_values(array_filter(array_map(self::googleGeoTargetId(...), $countries)));
    }

    public static function googleLanguageId(string $language): int
    {
        return self::GOOGLE_LANGUAGES[strtolower($language)] ?? self::GOOGLE_LANGUAGES['en'];
    }

    public static function languageName(string $language): string
    {
        return self::LANGUAGE_NAMES[strtolower($language)] ?? 'English';
    }

    public static function countryName(string $country): string
    {
        return self::COUNTRY_NAMES[strtoupper($country)] ?? strtoupper($country);
    }
}
