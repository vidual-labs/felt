<?php

declare(strict_types=1);

namespace App\Customers;

/**
 * Reads CSV exports as they come out of Excel, shops and CRMs: semicolon, comma or tab separated,
 * UTF-8 (with or without BOM) or Windows-1252.
 */
final class CsvReader
{
    public const MAX_ROWS = 50_000;

    public const MAX_COLUMNS = 80;

    /**
     * @return array{header: list<string>, rows: list<list<string>>, truncated: bool}
     *
     * @throws CustomerImportException
     */
    public static function parse(string $contents): array
    {
        $contents = self::toUtf8($contents);
        $delimiter = self::delimiter($contents);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new CustomerImportException('The file could not be read.');
        }
        fwrite($stream, $contents);
        rewind($stream);

        $header = null;
        $rows = [];
        $truncated = false;
        while (($line = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            /** @var list<string|null> $line */
            $cells = array_map(static fn (?string $c): string => trim((string) $c), $line);
            if (array_filter($cells, static fn (string $c): bool => $c !== '') === []) {
                continue; // blank line
            }
            if ($header === null) {
                $header = $cells;

                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }
            $rows[] = $cells;
        }
        fclose($stream);

        if ($header === null || count($header) < 2) {
            throw new CustomerImportException('The file needs a header row and at least two columns. Check that it is a CSV export (separated by ; , or tab).');
        }
        if (count($header) > self::MAX_COLUMNS) {
            throw new CustomerImportException(sprintf('The file has %d columns; at most %d are supported. Remove columns you do not need.', count($header), self::MAX_COLUMNS));
        }

        $header = array_map(static fn (string $h, int $i): string => $h !== '' ? mb_substr($h, 0, 80) : 'Column '.($i + 1), $header, array_keys($header));

        return ['header' => $header, 'rows' => $rows, 'truncated' => $truncated];
    }

    private static function toUtf8(string $contents): string
    {
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $converted = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
            $contents = is_string($converted) ? $converted : $contents;
        }

        return str_replace(["\r\n", "\r"], "\n", $contents);
    }

    /** The separator that splits the first lines into the most (and a consistent number of) columns. */
    private static function delimiter(string $contents): string
    {
        $lines = array_slice(array_values(array_filter(explode("\n", $contents), static fn (string $l): bool => trim($l) !== '')), 0, 5);
        $best = ';';
        $bestScore = 0;
        foreach ([';', ',', "\t", '|'] as $candidate) {
            $counts = array_map(static fn (string $l): int => count(str_getcsv($l, $candidate, '"', '')), $lines);
            if ($counts === [] || min($counts) < 2) {
                continue;
            }
            $score = min($counts) * (count(array_unique($counts)) === 1 ? 2 : 1);
            if ($score > $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        return $best;
    }
}
