<?php

declare(strict_types=1);

namespace App\Customers;

use App\Enums\CustomerField;
use App\Targeting\SensitiveAttributeGuard;
use Carbon\CarbonImmutable;

/**
 * Suggests what each CSV column means. Columns that identify a person (name, e-mail, phone, address,
 * customer number) or hold a sensitive category are locked: they are never mapped and never read again.
 */
final class ColumnDetector
{
    /** Headers that are identifiers when they are the whole header. */
    private const IDENTIFIER_EXACT = [
        'name', 'id', 'mail', 'kunde', 'customer', 'firma', 'company', 'unternehmen', 'kontakt', 'contact',
        'ansprechpartner', 'nr', 'nummer', 'number', 'adresse', 'address', 'anschrift', 'ip', 'str', 'no',
    ];

    /** Header word starts that always mean an identifier. */
    private const IDENTIFIER_WORDS = [
        'vorname', 'nachname', 'familienname', 'geburtsname', 'firstname', 'first name', 'lastname', 'last name',
        'full name', 'surname', 'given name', 'e mail', 'email', 'mailadresse', 'telefon', 'tel', 'phone', 'mobil',
        'handy', 'fax', 'strasse', 'straße', 'street', 'hausnummer', 'house number', 'address line', 'iban', 'bic',
        'kontonummer', 'account number', 'kundennummer', 'kunden id', 'kundenid', 'customer id', 'customer number',
        'customer no', 'user id', 'userid', 'steuernummer', 'steuer id', 'ust id', 'vat id', 'ip adresse',
        'ip address', 'firmenname', 'company name', 'kontaktperson', 'contact person', 'username', 'benutzername',
        'login', 'passwort', 'password', 'sozialversicherung', 'social security', 'ausweis', 'passport',
        'kd nr', 'kdnr', 'kunden nr', 'kundennr', 'kundenname', 'kunden name', 'name des', 'customer name', 'client name',
        'ansprechpartner', 'lieferadresse', 'rechnungsadresse', 'postanschrift', 'anschrift', 'str ', 'hausnr', 'rufnummer',
        'kontoinhaber', 'account holder', 'versichertennummer', 'insurance number', 'personalnummer', 'mitgliedsnummer',
        'mitglieds nr', 'member id', 'membership number', 'matrikelnummer', 'geburtsort', 'place of birth', 'kfz kennzeichen',
        'kennzeichen', 'license plate', 'licence plate',
    ];

    /** Headers whose last word ends like this name a per-person number ("Mitgliedsnummer", "Kd. Nr."). */
    private const IDENTIFIER_SUFFIX = '/(?:nummer|(?<![\p{L}])(?:nr|no))$/u';

    /** Header words for GDPR special categories that the targeting guard does not phrase as headers. */
    private const SENSITIVE_WORDS = [
        'konfession', 'religion', 'religionszugehörigkeit', 'diagnose', 'diagnosis', 'krankheit', 'erkrankung',
        'behinderung', 'disability', 'schwerbehindert', 'pflegegrad', 'nationalität', 'nationalitaet',
        'staatsangehörigkeit', 'staatsangehoerigkeit', 'nationality', 'citizenship', 'ethnie', 'ethnicity',
        'migrationshintergrund', 'sexuelle orientierung', 'sexual orientation', 'gewerkschaft', 'union membership',
        'partei', 'political', 'allergi', 'krankenkasse', 'krankenversicherung', 'health insurance', 'blutgruppe',
        'blood type', 'medikament', 'medication', 'befund', 'arzt', 'therapie', 'gesundheit', 'health',
        // Free text can hold anything about a person.
        'notiz', 'notes', 'bemerkung', 'anmerkung', 'kommentar', 'comment', 'freitext', 'free text', 'remarks',
        'beschreibung', 'description', 'nachricht', 'message',
    ];

    public function __construct(private readonly SensitiveAttributeGuard $guard) {}

    /**
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
     * @return list<array{index: int, header: string, suggested: string, locked: string|null, filled: float, examples: list<string>}>
     */
    public function detect(array $header, array $rows): array
    {
        $today = CarbonImmutable::now();
        $sample = array_slice($rows, 0, 2000);
        $columns = [];
        $taken = [];

        foreach ($header as $index => $name) {
            $values = array_values(array_filter(array_map(static fn (array $row): string => $row[$index] ?? '', $sample), static fn (string $v): bool => $v !== ''));
            $filled = $sample === [] ? 0.0 : round(count($values) / count($sample), 3);
            $normalized = self::normalize($name);

            $locked = $this->lockReason($normalized, $values);
            $suggested = CustomerField::Ignore;
            if ($locked === null) {
                foreach ($this->candidates($normalized, $values, $today) as $field) {
                    if (! isset($taken[$field->value])) {
                        $suggested = $field;
                        $taken[$field->value] = true;
                        break;
                    }
                }
            }

            $columns[] = [
                'index' => $index,
                'header' => $name,
                'suggested' => $suggested->value,
                'locked' => $locked,
                'filled' => $filled,
                'examples' => $locked === null ? self::commonValues($values) : [],
            ];
        }

        return $columns;
    }

    public static function normalize(string $header): string
    {
        $h = mb_strtolower(trim($header));
        $h = preg_replace('/[_\-.\/:#()\[\]]+/u', ' ', $h) ?? $h;

        return trim(preg_replace('/\s+/u', ' ', $h) ?? $h);
    }

    /**
     * @param  list<string>  $values
     * @return 'identifier'|'sensitive'|null
     */
    private function lockReason(string $header, array $values): ?string
    {
        if (in_array($header, self::IDENTIFIER_EXACT, true) || self::hasWord($header, self::IDENTIFIER_WORDS)
            || preg_match(self::IDENTIFIER_SUFFIX, $header) === 1) {
            return 'identifier';
        }
        if (self::hasWord($header, self::SENSITIVE_WORDS) || $this->guard->check($header) !== null) {
            return 'sensitive';
        }

        // Values that identify people, whatever the header says.
        $checked = array_slice($values, 0, 200);
        if ($checked !== []) {
            $identifying = count(array_filter($checked, static fn (string $v): bool => (bool) preg_match('/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i', $v)
                || (bool) preg_match('/^(\+|00)\d[\d\s\/()\-]{6,}$|^0\d{2,5}[\s\/\-]?\d[\d\s\-]{4,}$/', $v)
                || (bool) preg_match('/^[A-Z]{2}\d{2}\s?(\d{4}\s?){3,}/i', $v)));
            if ($identifying / count($checked) >= 0.3) {
                return 'identifier';
            }
        }

        return null;
    }

    /**
     * Fields this column could be, best first: header matches, confirmed by the values.
     *
     * @param  list<string>  $values
     * @return list<CustomerField>
     */
    private function candidates(string $header, array $values, CarbonImmutable $today): array
    {
        $scored = [];
        foreach (CustomerField::mappable() as $field) {
            $score = 0;
            foreach ($field->headerHints() as $hint) {
                if ($header === $hint) {
                    $score = max($score, 3);
                } elseif (self::hasWord($header, [$hint])) {
                    $score = max($score, 2);
                }
            }
            if ($score > 0 && self::valuesFit($field, $values, $today)) {
                $scored[$field->value] = $score;
            }
        }

        // No header hint: recognise unambiguous values.
        if ($scored === [] && $values !== [] && self::share($values, static fn (string $v): bool => CustomerValue::gender($v) !== null) >= 0.9) {
            $scored[CustomerField::Gender->value] = 1;
        }

        arsort($scored);

        return array_map(static fn (string $v): CustomerField => CustomerField::from($v), array_keys($scored));
    }

    /** @param  list<string>  $values */
    private static function valuesFit(CustomerField $field, array $values, CarbonImmutable $today): bool
    {
        if ($values === []) {
            return true; // an empty column can still be mapped; it will simply add nothing
        }

        return match ($field) {
            CustomerField::Age => self::share($values, static fn (string $v): bool => CustomerValue::age($v) !== null) >= 0.6,
            CustomerField::BirthDate => self::share($values, static fn (string $v): bool => CustomerValue::ageFromBirth($v, $today) !== null) >= 0.6,
            CustomerField::Revenue, CustomerField::Orders => self::share($values, static fn (string $v): bool => CustomerValue::number($v) !== null) >= 0.6,
            CustomerField::FirstPurchase, CustomerField::LastPurchase => self::share($values, static fn (string $v): bool => CustomerValue::date($v) !== null) >= 0.6,
            CustomerField::PostalCode => self::share($values, static fn (string $v): bool => CustomerValue::postalRegion($v) !== null) >= 0.6,
            CustomerField::Gender => self::share($values, static fn (string $v): bool => CustomerValue::gender($v) !== null) >= 0.6,
            default => true,
        };
    }

    /**
     * @param  list<string>  $values
     * @param  callable(string): bool  $test
     */
    private static function share(array $values, callable $test): float
    {
        $checked = array_slice($values, 0, 300);

        return $checked === [] ? 0.0 : count(array_filter($checked, $test)) / count($checked);
    }

    /** @param  list<string>  $words */
    private static function hasWord(string $header, array $words): bool
    {
        foreach ($words as $word) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'/u', $header) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Up to three values that occur at least {@see CustomerAggregator::MIN_GROUP} times, so the preview
     * never shows a value that belongs to a single customer.
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    private static function commonValues(array $values): array
    {
        $counts = [];
        foreach ($values as $value) {
            $key = mb_substr($value, 0, 40);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        arsort($counts);

        return array_slice(array_map('strval', array_keys(array_filter($counts, static fn (int $c): bool => $c >= CustomerAggregator::MIN_GROUP))), 0, 3);
    }
}
