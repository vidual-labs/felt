<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Deterministic synthetic customer exports, shaped like a German shop/CRM export.
 * Two groups: restaurants buying often and a lot, and private customers buying once and little.
 */
final class CustomerCsv
{
    public const SECRET_EMAIL_DOMAIN = 'kunde-geheim.example';

    public static function make(int $rows = 120, bool $twoGroups = true, string $delimiter = ';'): string
    {
        $lines = [implode($delimiter, ['Kundennummer', 'Vorname', 'Nachname', 'E-Mail', 'Telefon', 'Straße', 'PLZ', 'Ort', 'Anrede', 'Geburtsdatum', 'Branche', 'Umsatz gesamt', 'Anzahl Bestellungen', 'Kunde seit', 'Letzte Bestellung', 'Konfession'])];

        for ($i = 0; $i < $rows; $i++) {
            $b2b = $twoGroups && $i % 3 !== 0; // two thirds restaurants
            $year = $b2b ? 1970 + ($i % 15) : 1995 + ($i % 8);
            $lines[] = implode($delimiter, [
                'K'.(10000 + $i),
                'Vorname'.$i,
                'Nachname'.$i,
                'person'.$i.'@'.self::SECRET_EMAIL_DOMAIN,
                '+49 89 '.(1000000 + $i),
                'Musterstraße '.($i + 1),
                $b2b ? '803'.str_pad((string) ($i % 10), 2, '0', STR_PAD_LEFT) : '10'.str_pad((string) (100 + $i % 50), 3, '0', STR_PAD_LEFT),
                $b2b ? 'München' : 'Berlin',
                $i % 2 === 0 ? 'Herr' : 'Frau',
                sprintf('%02d.%02d.%d', 1 + $i % 28, 1 + $i % 12, $year),
                $b2b ? 'Gastronomie' : ($i % 2 === 0 ? 'Privat' : ''),
                $b2b ? number_format(4000 + ($i * 37) % 3000, 2, ',', '.') : number_format(60 + ($i * 13) % 90, 2, ',', ''),
                (string) ($b2b ? 8 + $i % 12 : 1 + $i % 2),
                sprintf('01.%02d.%d', 1 + $i % 12, $b2b ? 2018 + $i % 3 : 2024),
                sprintf('15.%02d.%d', 1 + $i % 9, $b2b ? 2026 : 2024),
                $i % 4 === 0 ? 'römisch-katholisch' : 'evangelisch',
            ]);
        }

        return implode("\n", $lines)."\n";
    }
}
