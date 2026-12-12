<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a column of an imported customer CSV means. Identifiers (name, e-mail, phone, address, customer
 * number) are deliberately not in this list: such columns are detected and never read.
 */
enum CustomerField: string
{
    use HasOptions;

    case Ignore = 'ignore';
    case Age = 'age';
    case BirthDate = 'birth_date';
    case Gender = 'gender';
    case PostalCode = 'postal_code';
    case City = 'city';
    case Country = 'country';
    case Industry = 'industry';
    case CompanySize = 'company_size';
    case JobTitle = 'job_title';
    case Revenue = 'revenue';
    case Orders = 'orders';
    case FirstPurchase = 'first_purchase';
    case LastPurchase = 'last_purchase';
    case Product = 'product';
    case Channel = 'channel';

    public function label(): string
    {
        return match ($this) {
            self::Ignore => 'Ignore',
            self::Age => 'Age (years)',
            self::BirthDate => 'Date or year of birth',
            self::Gender => 'Gender',
            self::PostalCode => 'Postal code',
            self::City => 'City',
            self::Country => 'Country',
            self::Industry => 'Industry',
            self::CompanySize => 'Company size',
            self::JobTitle => 'Job title / role',
            self::Revenue => 'Revenue per customer',
            self::Orders => 'Number of orders',
            self::FirstPurchase => 'First purchase / customer since',
            self::LastPurchase => 'Last purchase',
            self::Product => 'Product / category',
            self::Channel => 'Acquisition channel',
        };
    }

    /**
     * Header words (lower case, German and English) that suggest this field. Matched as whole words or
     * word starts after normalising separators.
     *
     * @return list<string>
     */
    public function headerHints(): array
    {
        return match ($this) {
            self::Ignore => [],
            self::Age => ['alter', 'age', 'lebensalter'],
            self::BirthDate => ['geburtsdatum', 'geburtsjahr', 'geboren', 'birthdate', 'birthday', 'date of birth', 'dob', 'birth year', 'jahrgang'],
            self::Gender => ['geschlecht', 'gender', 'sex', 'anrede', 'salutation'],
            self::PostalCode => ['plz', 'postleitzahl', 'postal code', 'postcode', 'zip', 'zip code'],
            self::City => ['ort', 'stadt', 'city', 'town', 'wohnort'],
            self::Country => ['land', 'country', 'staat'],
            self::Industry => ['branche', 'industry', 'sector', 'sektor', 'wirtschaftszweig'],
            self::CompanySize => ['mitarbeiter', 'mitarbeiterzahl', 'employees', 'company size', 'unternehmensgroesse', 'unternehmensgröße', 'firmengroesse', 'firmengröße', 'headcount'],
            self::JobTitle => ['position', 'funktion', 'jobtitel', 'job title', 'title', 'role', 'rolle', 'beruf', 'abteilung', 'department'],
            self::Revenue => ['umsatz', 'revenue', 'sales', 'betrag', 'amount', 'clv', 'lifetime value', 'customer value', 'warenwert', 'spend', 'total spent'],
            self::Orders => ['bestellungen', 'anzahl bestellungen', 'orders', 'order count', 'käufe', 'kaeufe', 'purchases', 'buchungen', 'bookings', 'auftraege', 'aufträge'],
            self::FirstPurchase => ['kunde seit', 'customer since', 'erstkauf', 'first order', 'first purchase', 'registriert', 'registered', 'signup', 'anmeldedatum'],
            self::LastPurchase => ['letzte bestellung', 'letzter kauf', 'last order', 'last purchase', 'letzte buchung', 'last booking', 'last activity'],
            self::Product => ['produkt', 'product', 'kategorie', 'category', 'artikel', 'sortiment', 'leistung', 'service', 'tarif', 'plan'],
            self::Channel => ['kanal', 'channel', 'quelle', 'source', 'herkunft', 'utm source', 'acquisition', 'akquise'],
        };
    }

    public function isNumeric(): bool
    {
        return in_array($this, [self::Age, self::Revenue, self::Orders], true);
    }

    public function isDate(): bool
    {
        return in_array($this, [self::BirthDate, self::FirstPurchase, self::LastPurchase], true);
    }

    /**
     * Fields that can be mapped by the operator (everything except Ignore).
     *
     * @return list<self>
     */
    public static function mappable(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $f): bool => $f !== self::Ignore));
    }
}
