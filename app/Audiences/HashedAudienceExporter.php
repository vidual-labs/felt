<?php

declare(strict_types=1);

namespace App\Audiences;

use App\Customers\ColumnDetector;
use App\Customers\CsvReader;
use App\Customers\CustomerAggregator;
use App\Customers\CustomerImporter;
use App\Customers\CustomerImportException;
use App\Customers\CustomerSegmenter;
use App\Enums\CustomerField;
use App\Enums\Platform;
use App\Models\CustomerImport;
use App\Models\Project;
use App\Targeting\PlatformRecommender;
use RuntimeException;
use ZipArchive;

/**
 * Builds hashed customer lists for Meta, Google Customer Match and LinkedIn Matched Audiences from a
 * customer file uploaded for this purpose. Everything happens in memory within one request: identifiers
 * are normalised and SHA-256 hashed, the files are zipped into a temporary file that the caller streams
 * once and deletes. Nothing is stored, plaintext or hashed.
 */
final class HashedAudienceExporter
{
    /** Header words per identifier, matched like the customer import matches headers. */
    private const HEADERS = [
        'email' => ['e mail', 'email', 'mail', 'mailadresse', 'e mail adresse', 'emailadresse'],
        'first_name' => ['vorname', 'firstname', 'first name', 'given name', 'forename'],
        'last_name' => ['nachname', 'familienname', 'lastname', 'last name', 'surname', 'family name'],
        'full_name' => ['name', 'full name', 'kundenname', 'kunden name', 'customer name', 'kontaktperson', 'contact person', 'ansprechpartner'],
        'postal_code' => ['plz', 'postleitzahl', 'postal code', 'postcode', 'zip', 'zip code'],
        'country' => ['land', 'country', 'staat', 'country code', 'ländercode', 'laendercode'],
    ];

    public function __construct(
        private readonly CustomerAudiencePlanner $planner,
        private readonly CustomerSegmenter $segmenter,
        private readonly PlatformRecommender $platforms,
    ) {}

    /**
     * Builds the ZIP and returns its path in the system temp directory. The caller deletes it.
     *
     * @return array{path: string, summary: array{people: int, identifiers: list<string>, lists: array<string, array<string, int|string>>, segment_note: string|null}}
     *
     * @throws CustomerImportException
     */
    public function export(Project $project, string $contents): array
    {
        $import = $project->readyCustomerImport();
        if ($import === null) {
            throw new CustomerImportException('Import the customer data first; the lists follow its segments.');
        }
        if (strlen($contents) > CustomerImporter::MAX_BYTES) {
            throw new CustomerImportException('The file is larger than 10 MB. Export only the columns you need.');
        }

        $parsed = CsvReader::parse($contents);
        unset($contents);
        $columns = $this->identifierColumns($parsed['header'], $parsed['rows']);
        if (! isset($columns['email']) && ! (isset($columns['postal_code']) && (isset($columns['last_name']) || isset($columns['full_name'])))) {
            throw new CustomerImportException('No e-mail column was found (and no name and postal code columns). The lists need e-mail addresses, or names with postal code and country.');
        }

        $defaultCountry = count($project->countries()) === 1 ? $project->countries()[0] : null;
        $people = $this->people($parsed['rows'], $columns, $defaultCountry);
        [$assignments, $segmentNote] = $this->segments($import, $parsed['header'], $parsed['rows']);
        unset($parsed);

        $peopleCount = count($people);
        $withLinkedIn = $this->platforms->includesLinkedIn($project);
        $withTikTok = $this->platforms->includesTikTok($project);
        $lists = $this->planner->lists($import);
        $files = [];
        $counts = [];
        foreach ($lists as $list) {
            $members = [];
            foreach ($people as $row => $person) {
                if ($list['segment'] === null || ($assignments[$row] ?? null) === $list['segment']) {
                    $members[] = $person;
                }
            }
            if ($list['segment'] !== null && count($members) < CustomerAggregator::MIN_GROUP) {
                continue;
            }
            foreach (CustomerAudiencePlanner::platforms($withLinkedIn, $withTikTok) as $platform) {
                [$csv, $rows] = $this->file($platform, $members);
                $files[CustomerAudiencePlanner::file($platform, $list['id'])] = $csv;
                $counts[$list['id']]['name'] = $list['name'];
                $counts[$list['id']][$platform->value] = $rows;
            }
        }
        unset($people);

        $summary = [
            'people' => $peopleCount,
            'identifiers' => array_keys($columns),
            'lists' => $counts,
            'segment_note' => $segmentNote,
        ];
        $files['README.txt'] = $this->readme($project, $columns, $counts, $segmentNote, $defaultCountry, $withLinkedIn, $withTikTok);

        return ['path' => $this->zip($files), 'summary' => $summary];
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
     * @return array<string, int> identifier => column index
     */
    public function identifierColumns(array $header, array $rows): array
    {
        $found = [];
        foreach (self::HEADERS as $identifier => $words) {
            foreach ($header as $index => $name) {
                $normalized = ColumnDetector::normalize($name);
                if (in_array($index, $found, true) || ! self::headerMatches($identifier, $normalized, $words)) {
                    continue;
                }
                $found[$identifier] = $index;
                break;
            }
        }

        // The e-mail column must hold e-mail addresses ("Newsletter E-Mail: ja/nein" does not); without a
        // matching header it is recognised by its values alone.
        if (isset($found['email']) && self::emailShare($rows, $found['email']) < 0.3) {
            unset($found['email']);
        }
        if (! isset($found['email'])) {
            foreach (array_keys($header) as $index) {
                if (! in_array($index, $found, true) && self::emailShare($rows, $index) >= 0.6) {
                    $found['email'] = $index;
                    break;
                }
            }
        }
        if (isset($found['first_name'], $found['last_name'])) {
            unset($found['full_name']);
        }

        return $found;
    }

    /** @param  list<list<string>>  $rows */
    private static function emailShare(array $rows, int $index): float
    {
        $values = array_filter(array_map(static fn (array $r): string => $r[$index] ?? '', array_slice($rows, 0, 200)), static fn (string $v): bool => $v !== '');

        return $values === [] ? 0.0 : count(array_filter($values, static fn (string $v): bool => IdentifierNormalizer::email($v) !== null)) / count($values);
    }

    /** @param  list<string>  $words */
    private static function headerMatches(string $identifier, string $header, array $words): bool
    {
        // A bare "name" or "land" is ambiguous inside longer headers ("Firmenname", "Bundesland"): whole header only.
        if (in_array($identifier, ['full_name', 'country'], true)) {
            return in_array($header, $words, true);
        }
        foreach ($words as $word) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}])/u', $header) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * One normalised record per usable row, keyed by row number; duplicates (same e-mail, or same name and
     * address) are kept once.
     *
     * @param  list<list<string>>  $rows
     * @param  array<string, int>  $columns
     * @return array<int, array{email: string|null, first_name: string|null, last_name: string|null, postal_code: string|null, country: string|null}>
     */
    private function people(array $rows, array $columns, ?string $defaultCountry): array
    {
        $people = [];
        $seen = [];
        foreach ($rows as $row => $cells) {
            $value = static fn (string $identifier): string => isset($columns[$identifier]) ? trim($cells[$columns[$identifier]] ?? '') : '';

            $first = IdentifierNormalizer::name($value('first_name'));
            $last = IdentifierNormalizer::name($value('last_name'));
            if (isset($columns['full_name']) && ($first === null || $last === null)) {
                [$first, $last] = IdentifierNormalizer::splitName($value('full_name'));
            }
            $country = $value('country') !== '' ? IdentifierNormalizer::country($value('country')) : $defaultCountry;
            $person = [
                'email' => IdentifierNormalizer::email($value('email')),
                'first_name' => $first,
                'last_name' => $last,
                'postal_code' => IdentifierNormalizer::postalCode($value('postal_code')),
                'country' => $country,
            ];
            if ($person['email'] === null && ! self::hasAddress($person)) {
                continue;
            }

            $key = $person['email'] ?? implode('|', [$first, $last, $person['postal_code'], $country]);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $people[$row] = $person;
        }

        return $people;
    }

    /** @param  array{email: string|null, first_name: string|null, last_name: string|null, postal_code: string|null, country: string|null}  $person */
    private static function hasAddress(array $person): bool
    {
        return $person['first_name'] !== null && $person['last_name'] !== null && $person['postal_code'] !== null && $person['country'] !== null;
    }

    /**
     * Segment index per row (row number => segment), using the stored segment model and the columns the
     * import mapped, found again by their headers.
     *
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
     * @return array{0: array<int, int>, 1: string|null}
     */
    private function segments(CustomerImport $import, array $header, array $rows): array
    {
        if ($import->segmentList() === []) {
            return [[], null];
        }
        $model = $import->assignmentModel();
        if ($model === null) {
            return [[], 'The customer data was imported before felt kept what it needs to sort customers into segments. Upload it again under Customers to get one list per segment.'];
        }

        $byHeader = [];
        foreach ($header as $index => $name) {
            $byHeader[ColumnDetector::normalize($name)] ??= $index;
        }
        $mapping = [];
        $missing = [];
        foreach ($import->columns ?? [] as $column) {
            $field = $import->mapping[$column['index']] ?? $import->mapping[(string) $column['index']] ?? null;
            if ($field === null) {
                continue;
            }
            $index = $byHeader[ColumnDetector::normalize($column['header'])] ?? null;
            if ($index === null) {
                $missing[] = $column['header'];

                continue;
            }
            $mapping[$index] = CustomerField::from((string) $field);
        }
        if ($missing !== []) {
            return [[], sprintf('No per-segment lists: the file lacks the column(s) %s that the segments were built from. Upload the same export as under Customers.', implode(', ', array_map(static fn (string $h): string => '"'.$h.'"', $missing)))];
        }

        $assignments = [];
        foreach (CustomerAggregator::records($rows, $mapping) as $row => $record) {
            $assignments[$row] = $this->segmenter->assign($model, $record);
        }

        return [$assignments, null];
    }

    /**
     * @param  list<array{email: string|null, first_name: string|null, last_name: string|null, postal_code: string|null, country: string|null}>  $people
     * @return array{0: string, 1: int} CSV and number of data rows
     */
    private function file(Platform $platform, array $people): array
    {
        $h = IdentifierNormalizer::hash(...);
        $lines = [];
        foreach ($people as $p) {
            $address = self::hasAddress($p);
            $line = match ($platform) {
                // Meta: every column hashed, country as lower-case ISO code.
                Platform::Meta => [
                    $p['email'] !== null ? $h($p['email']) : '',
                    $address ? $h((string) $p['first_name']) : '',
                    $address ? $h((string) $p['last_name']) : '',
                    $address ? $h((string) $p['postal_code']) : '',
                    $address ? $h(strtolower((string) $p['country'])) : '',
                ],
                // Google: e-mail and names hashed, country and postal code in plain text (required by Customer Match).
                Platform::Google => [
                    $p['email'] !== null ? $h(IdentifierNormalizer::googleEmail($p['email'])) : '',
                    $address ? $h((string) $p['first_name']) : '',
                    $address ? $h((string) $p['last_name']) : '',
                    $address ? (string) $p['country'] : '',
                    $address ? (string) $p['postal_code'] : '',
                ],
                // LinkedIn and TikTok: hashed e-mail only.
                Platform::LinkedIn, Platform::TikTok => $p['email'] !== null ? [$h($p['email'])] : null,
            };
            if ($line !== null) {
                $lines[] = implode(',', $line);
            }
        }

        $header = match ($platform) {
            Platform::Meta => 'email,fn,ln,zip,country',
            Platform::Google => 'Email,First Name,Last Name,Country,Zip',
            Platform::LinkedIn => 'email',
            Platform::TikTok => 'Email_SHA256',
        };

        return [$header."\n".implode("\n", $lines).($lines === [] ? '' : "\n"), count($lines)];
    }

    /**
     * @param  array<string, int>  $columns
     * @param  array<string, array<string, int|string>>  $counts
     */
    private function readme(Project $project, array $columns, array $counts, ?string $segmentNote, ?string $defaultCountry, bool $withLinkedIn, bool $withTikTok): string
    {
        $minimums = (array) config('felt.customer_list_min_sizes');
        $out = [];
        $out[] = sprintf('Hashed customer lists for %s, built by felt on %s.', $project->client_name, now()->format('Y-m-d H:i'));
        $out[] = '';
        $out[] = 'Upload each file to its platform, then delete this archive. felt does not keep a copy.';
        $out[] = 'Identifiers were normalised as the platforms require and hashed with SHA-256. Rows with neither an e-mail';
        $out[] = 'address nor first name, last name, postal code and country were left out; duplicates were kept once.';
        $out[] = '';
        $out[] = 'Columns used: '.implode(', ', array_map(static fn (string $k): string => str_replace('_', ' ', $k), array_keys($columns))).'.';
        if (! isset($columns['country']) && $defaultCountry !== null) {
            $out[] = sprintf('No country column: country %s (the project region) was used for name + postal code matching.', $defaultCountry);
        } elseif (! isset($columns['country']) && (isset($columns['last_name']) || isset($columns['full_name']))) {
            $out[] = 'No country column and the project covers several countries: names and postal codes were not used, only e-mail addresses. Add a country column to match on them too.';
        }
        if ($segmentNote !== null) {
            $out[] = $segmentNote;
        }
        $out[] = '';
        $out[] = 'Rows per file:';
        foreach ($counts as $id => $count) {
            $parts = [];
            foreach (CustomerAudiencePlanner::platforms($withLinkedIn, $withTikTok) as $platform) {
                $rows = (int) ($count[$platform->value] ?? 0);
                $minimum = (int) ($minimums[$platform->value] ?? 100);
                $parts[] = sprintf('%s %s%s', $platform->label(), number_format($rows), $rows < $minimum ? sprintf(' (below the %s minimum of %d matched people)', $platform->label(), $minimum) : '');
            }
            $out[] = sprintf('- %s (%s): %s', $count['name'], $id, implode(' · ', $parts));
        }
        $out[] = '';
        $out[] = 'Meta (Ads Manager > Audiences > Custom audience > Customer list): meta/*.csv, all columns hashed.';
        $out[] = 'Google (Audience manager > Customer list): google/*.csv; country and postal code stay unhashed, as Google requires.';
        if ($withLinkedIn) {
            $out[] = 'LinkedIn (Campaign Manager > Audiences > Contact list): linkedin/*.csv, hashed e-mail only.';
        }
        if ($withTikTok) {
            $out[] = 'TikTok (Ads Manager > Assets > Audiences > Custom audience > Customer file): tiktok/*.csv, hashed e-mail only (ID type "Email", SHA-256).';
        }
        $out[] = '';
        $out[] = 'Only upload customer data the client may use for advertising, and keep the platforms\' customer list terms.';

        return implode("\n", $out)."\n";
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'felt-audiences-');
        if ($path === false) {
            throw new RuntimeException('Could not create a temporary file for the export.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            throw new RuntimeException('Could not create the export archive.');
        }
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }
}
