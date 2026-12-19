<?php

declare(strict_types=1);

namespace App\Audiences;

/**
 * Normalises customer identifiers the way the ad platforms expect them before SHA-256 hashing, so the
 * hashes match theirs. Rules follow the platforms' formatting guidelines for customer lists:
 * - e-mail: trimmed, lower case; Google also drops dots before @gmail.com / @googlemail.com
 * - names: lower case, no punctuation or spaces, accented letters kept (UTF-8), titles left out
 * - postal code: lower case, no spaces or dashes
 * - country: ISO 3166-1 alpha-2
 */
final class IdentifierNormalizer
{
    /** Country names and codes seen in DACH customer exports => ISO 3166-1 alpha-2. */
    private const COUNTRIES = [
        'de' => 'DE', 'deu' => 'DE', 'deutschland' => 'DE', 'germany' => 'DE', 'allemagne' => 'DE', 'germania' => 'DE',
        'brd' => 'DE', 'bundesrepublik deutschland' => 'DE', 'd' => 'DE',
        'at' => 'AT', 'aut' => 'AT', 'österreich' => 'AT', 'oesterreich' => 'AT', 'austria' => 'AT', 'autriche' => 'AT', 'a' => 'AT',
        'ch' => 'CH', 'che' => 'CH', 'schweiz' => 'CH', 'switzerland' => 'CH', 'suisse' => 'CH', 'svizzera' => 'CH', 'svizra' => 'CH',
        'li' => 'LI', 'lie' => 'LI', 'liechtenstein' => 'LI', 'fl' => 'LI',
        'lu' => 'LU', 'lux' => 'LU', 'luxemburg' => 'LU', 'luxembourg' => 'LU', 'l' => 'LU',
        'nl' => 'NL', 'nld' => 'NL', 'niederlande' => 'NL', 'netherlands' => 'NL', 'holland' => 'NL',
        'be' => 'BE', 'bel' => 'BE', 'belgien' => 'BE', 'belgium' => 'BE', 'belgique' => 'BE',
        'fr' => 'FR', 'fra' => 'FR', 'frankreich' => 'FR', 'france' => 'FR',
        'it' => 'IT', 'ita' => 'IT', 'italien' => 'IT', 'italy' => 'IT', 'italia' => 'IT',
        'pl' => 'PL', 'pol' => 'PL', 'polen' => 'PL', 'poland' => 'PL', 'polska' => 'PL',
        'cz' => 'CZ', 'cze' => 'CZ', 'tschechien' => 'CZ', 'czechia' => 'CZ', 'czech republic' => 'CZ',
        'dk' => 'DK', 'dnk' => 'DK', 'dänemark' => 'DK', 'daenemark' => 'DK', 'denmark' => 'DK',
        'es' => 'ES', 'esp' => 'ES', 'spanien' => 'ES', 'spain' => 'ES', 'españa' => 'ES',
        'gb' => 'GB', 'uk' => 'GB', 'gbr' => 'GB', 'großbritannien' => 'GB', 'grossbritannien' => 'GB', 'united kingdom' => 'GB',
        'vereinigtes königreich' => 'GB', 'england' => 'GB',
        'us' => 'US', 'usa' => 'US', 'vereinigte staaten' => 'US', 'united states' => 'US',
        'se' => 'SE', 'schweden' => 'SE', 'sweden' => 'SE', 'no' => 'NO', 'norwegen' => 'NO', 'norway' => 'NO',
        'hu' => 'HU', 'ungarn' => 'HU', 'hungary' => 'HU', 'si' => 'SI', 'slowenien' => 'SI', 'slovenia' => 'SI',
        'hr' => 'HR', 'kroatien' => 'HR', 'croatia' => 'HR', 'sk' => 'SK', 'slowakei' => 'SK', 'slovakia' => 'SK',
    ];

    /** Titles and suffixes that are not part of a name. */
    private const NAME_PARTS_DROPPED = [
        'herr', 'frau', 'hr', 'fr', 'mr', 'mrs', 'ms', 'miss', 'dr', 'prof', 'professor', 'dipl', 'ing', 'mag', 'jr', 'sr',
    ];

    public static function email(string $value): ?string
    {
        $email = mb_strtolower(preg_replace('/\s+/u', '', $value) ?? '');

        return preg_match('/^[^@\s]+@[^@\s]+\.[\p{L}]{2,}$/u', $email) === 1 ? $email : null;
    }

    /** Google drops the dots of the local part of Gmail addresses before hashing. */
    public static function googleEmail(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2);
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
        }

        return $local.'@'.$domain;
    }

    public static function name(string $value): ?string
    {
        $words = preg_split('/[\s.,]+/u', mb_strtolower(trim($value))) ?: [];
        $words = array_filter($words, static fn (string $w): bool => $w !== '' && ! in_array($w, self::NAME_PARTS_DROPPED, true));
        $name = preg_replace('/[^\p{L}\p{M}]+/u', '', implode('', $words)) ?? '';

        return $name !== '' ? $name : null;
    }

    /**
     * Splits a full name ("Max Mustermann", "Mustermann, Max", "Dr. Erika Mustermann") into first and last name.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public static function splitName(string $value): array
    {
        $value = trim($value);
        if (str_contains($value, ',')) {
            [$last, $first] = array_map('trim', explode(',', $value, 2));

            return [self::name($first), self::name($last)];
        }

        $words = array_values(array_filter(
            preg_split('/\s+/u', $value) ?: [],
            static fn (string $w): bool => ! in_array(rtrim(mb_strtolower($w), '.'), self::NAME_PARTS_DROPPED, true),
        ));
        if (count($words) < 2) {
            return [null, null];
        }

        return [self::name($words[0]), self::name((string) end($words))];
    }

    public static function postalCode(string $value): ?string
    {
        $zip = preg_replace('/^\s*(?:D|A|CH|FL|L)\s*-\s*(?=\d)/i', '', $value) ?? $value; // "D-10115", "A-1010", "CH-8001"
        $zip = mb_strtolower(preg_replace('/[\s\-]+/u', '', $zip) ?? '');

        return preg_match('/^[\p{L}\p{N}]{3,10}$/u', $zip) === 1 ? $zip : null;
    }

    public static function country(string $value): ?string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''));

        return self::COUNTRIES[$key] ?? null;
    }

    public static function hash(string $normalized): string
    {
        return hash('sha256', $normalized);
    }
}
