<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Customers\ColumnDetector;
use App\Customers\CsvReader;
use App\Customers\CustomerAggregator;
use App\Customers\CustomerImportException;
use App\Customers\CustomerSegmenter;
use App\Customers\CustomerValue;
use App\Customers\SegmentModel;
use App\Enums\CustomerField;
use Carbon\CarbonImmutable;
use Tests\Support\CustomerCsv;
use Tests\TestCase;

final class CustomerDataTest extends TestCase
{
    public function test_values_from_german_and_english_exports_are_parsed(): void
    {
        $this->assertSame(1234.56, CustomerValue::number('1.234,56 €'));
        $this->assertSame(1234.56, CustomerValue::number('1,234.56'));
        $this->assertSame(1.5, CustomerValue::number('1,5'));
        $this->assertSame(1234.0, CustomerValue::number('1,234'));
        $this->assertSame(1234567.0, CustomerValue::number('1.234.567'));
        $this->assertNull(CustomerValue::number('n/a'));

        $this->assertSame('2024-12-31', CustomerValue::date('31.12.2024')?->toDateString());
        $this->assertSame('2024-12-31', CustomerValue::date('2024-12-31')?->toDateString());
        $this->assertSame(1990, CustomerValue::date('1990')?->year);
        $this->assertNull(CustomerValue::date('gestern'));

        $this->assertSame(36, CustomerValue::ageFromBirth('01.06.1990', CarbonImmutable::createStrict(2026, 12, 12)));
        $this->assertSame('female', CustomerValue::gender('Frau'));
        $this->assertSame('male', CustomerValue::gender('m'));
        $this->assertSame('80', CustomerValue::postalRegion('80331'));
        $this->assertSame('10', CustomerValue::postalRegion('1010')); // Vienna
        $this->assertNull(CustomerValue::category('k.A.'));
    }

    public function test_the_reader_handles_excel_exports(): void
    {
        $windows1252 = mb_convert_encoding("Ort;Umsatz\nMünchen;12,50\n", 'Windows-1252', 'UTF-8');
        $parsed = CsvReader::parse((string) $windows1252);
        $this->assertSame(['Ort', 'Umsatz'], $parsed['header']);
        $this->assertSame([['München', '12,50']], $parsed['rows']);

        $parsed = CsvReader::parse("\xEF\xBB\xBFcity,revenue\r\n\"Munich, Bavaria\",12.50\r\n\r\n");
        $this->assertSame(['city', 'revenue'], $parsed['header']);
        $this->assertSame([['Munich, Bavaria', '12.50']], $parsed['rows']);

        $this->expectException(CustomerImportException::class);
        CsvReader::parse("just one column\nvalue\n");
    }

    public function test_identifiers_and_sensitive_columns_are_locked_and_profile_columns_suggested(): void
    {
        $parsed = CsvReader::parse(CustomerCsv::make());
        $columns = app(ColumnDetector::class)->detect($parsed['header'], $parsed['rows']);
        $byHeader = array_column($columns, null, 'header');

        foreach (['Kundennummer', 'Vorname', 'Nachname', 'E-Mail', 'Telefon', 'Straße'] as $header) {
            $this->assertSame('identifier', $byHeader[$header]['locked'], $header);
            $this->assertSame([], $byHeader[$header]['examples'], $header);
        }
        $this->assertSame('sensitive', $byHeader['Konfession']['locked']);

        $expected = [
            'PLZ' => CustomerField::PostalCode, 'Ort' => CustomerField::City, 'Anrede' => CustomerField::Gender,
            'Geburtsdatum' => CustomerField::BirthDate, 'Branche' => CustomerField::Industry,
            'Umsatz gesamt' => CustomerField::Revenue, 'Anzahl Bestellungen' => CustomerField::Orders,
            'Kunde seit' => CustomerField::FirstPurchase, 'Letzte Bestellung' => CustomerField::LastPurchase,
        ];
        foreach ($expected as $header => $field) {
            $this->assertNull($byHeader[$header]['locked'], $header);
            $this->assertSame($field->value, $byHeader[$header]['suggested'], $header);
        }

        // Examples only show values shared by at least five customers.
        $this->assertContains('München', $byHeader['Ort']['examples']);
        foreach ($columns as $column) {
            $values = array_column($parsed['rows'], $column['index']);
            foreach ($column['examples'] as $example) {
                $this->assertGreaterThanOrEqual(5, count(array_keys($values, $example, true)), $column['header'].': '.$example);
            }
        }
    }

    public function test_german_identifier_health_and_free_text_headers_are_locked(): void
    {
        $columns = app(ColumnDetector::class)->detect([
            'Kd-Nr.', 'Kundenname', 'Lieferadresse', 'Str.', 'Hausnr.', 'Mitgliedsnummer', 'Geburtsort',
            'Allergien', 'Krankenkasse', 'Notizen', 'PLZ', 'Branche',
        ], []);
        $locked = array_column($columns, 'locked', 'header');

        foreach (['Kd-Nr.', 'Kundenname', 'Lieferadresse', 'Str.', 'Hausnr.', 'Mitgliedsnummer', 'Geburtsort'] as $header) {
            $this->assertSame('identifier', $locked[$header], $header);
        }
        foreach (['Allergien', 'Krankenkasse', 'Notizen'] as $header) {
            $this->assertSame('sensitive', $locked[$header], $header);
        }
        $this->assertNull($locked['PLZ']);
        $this->assertNull($locked['Branche']);
    }

    public function test_e_mail_and_phone_values_lock_a_column_whatever_its_header(): void
    {
        $rows = array_map(static fn (int $i): array => ['info'.$i.'@example.org', '+43 1 '.(500000 + $i), 'Wien'], range(1, 30));
        $columns = app(ColumnDetector::class)->detect(['Info', 'Erreichbar', 'Ort'], $rows);

        $this->assertSame('identifier', $columns[0]['locked']);
        $this->assertSame('identifier', $columns[1]['locked']);
        $this->assertNull($columns[2]['locked']);
    }

    public function test_aggregates_never_show_groups_smaller_than_five(): void
    {
        $records = [];
        foreach (range(1, 30) as $i) {
            $records[] = ['city' => $i <= 25 ? 'München' : 'Ort'.$i, 'revenue' => (float) $i, 'orders' => $i % 2 + 1];
        }

        $aggregates = CustomerAggregator::aggregate($records);
        /** @var array<string, mixed> $city */
        $city = collect($aggregates['fields'])->firstWhere('key', 'city');

        $this->assertSame(30, $aggregates['rows']);
        $this->assertSame([['value' => 'München', 'count' => 25, 'share' => 0.833]], $city['buckets']);
        $this->assertSame(5, $city['other']);
        /** @var array<string, mixed> $revenue */
        $revenue = collect($aggregates['fields'])->firstWhere('key', 'revenue');
        $this->assertSame(15.5, $revenue['median']);
        $this->assertContains('50% of customers ordered more than once.', $aggregates['highlights']);
        $this->assertStringContainsString('Revenue per customer: median', CustomerAggregator::summary($aggregates));
    }

    public function test_records_keep_only_mapped_profile_fields(): void
    {
        $parsed = CsvReader::parse(CustomerCsv::make(30));
        $index = array_flip($parsed['header']);
        $records = CustomerAggregator::records($parsed['rows'], [
            $index['PLZ'] => CustomerField::PostalCode,
            $index['Umsatz gesamt'] => CustomerField::Revenue,
        ]);

        $this->assertCount(30, $records);
        $this->assertSame(['postal_region', 'revenue'], array_keys($records[1]));
        $this->assertStringNotContainsString(CustomerCsv::SECRET_EMAIL_DOMAIN, (string) json_encode($records));
    }

    public function test_segments_are_found_described_and_deterministic(): void
    {
        $records = $this->records(CustomerCsv::make(150));

        $segments = (new CustomerSegmenter)->segment($records);
        $again = (new CustomerSegmenter)->segment($records);

        $this->assertSame($segments, $again);
        $this->assertGreaterThanOrEqual(2, count($segments));
        $this->assertSame('Segment A', $segments[0]['name']);
        $this->assertGreaterThanOrEqual(10, min([PHP_INT_MAX, ...array_column($segments, 'size')]));
        $traits = implode(' | ', array_merge(...array_column($segments, 'traits')));
        $this->assertStringContainsString('Gastronomie', $traits);
    }

    public function test_the_segment_model_places_every_customer_in_its_own_segment(): void
    {
        $records = $this->records(CustomerCsv::make(150));
        $segmenter = new CustomerSegmenter;
        $analysis = $segmenter->analyse($records);
        $this->assertNotNull($analysis['model']);
        $this->assertCount(count($analysis['segments']), $analysis['model']->centroids);

        // Stored and read back (as the import does), the model still assigns the same way.
        $model = SegmentModel::fromArray(json_decode((string) json_encode($analysis['model']->toArray()), true));
        $this->assertNotNull($model);
        $counts = array_count_values(array_map(static fn (array $r): int => $segmenter->assign($model, $r), $records));
        ksort($counts);
        $this->assertSame(array_column($analysis['segments'], 'size'), array_values($counts));

        $this->assertNull(SegmentModel::fromArray(null));
        $this->assertNull(SegmentModel::fromArray(['numeric' => [], 'categorical' => [], 'centroids' => []]));
    }

    public function test_no_segments_for_small_or_uniform_customer_bases(): void
    {
        $this->assertSame([], (new CustomerSegmenter)->segment($this->records(CustomerCsv::make(40))));
        $uniform = array_fill(0, 80, ['city' => 'München', 'industry' => 'Gastronomie', 'revenue' => 100.0, 'orders' => 2]);
        $this->assertSame([], (new CustomerSegmenter)->segment($uniform));
    }

    /** @return list<array<string, string|int|float|null>> */
    private function records(string $csv): array
    {
        $parsed = CsvReader::parse($csv);
        $mapping = [];
        foreach (app(ColumnDetector::class)->detect($parsed['header'], $parsed['rows']) as $column) {
            if ($column['locked'] === null && $column['suggested'] !== 'ignore') {
                $mapping[$column['index']] = CustomerField::from($column['suggested']);
            }
        }

        return CustomerAggregator::records($parsed['rows'], $mapping, CarbonImmutable::createStrict(2026, 12, 12));
    }
}
