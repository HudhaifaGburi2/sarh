<?php

namespace App\Certificates\Sheet;

use DateInterval;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

/** Reads a returned sheet: finds the row of headings, then gives each row under it as text. */
final class SheetReader
{
    public const MAX_ROWS = 1000;

    private const MAX_COLUMNS = 60;

    /** Bytes. A thousand full rows are under one million. */
    private const MAX_UNPACKED = 50_000_000;

    /** A title, a logo or a date may stand above the headings. */
    private const HEADINGS_WITHIN = 15;

    /** So many blank rows after another are the end: a stray mark far below must not be waited for. */
    private const BLANK_ROWS = 200;

    /**
     * @return list<array{line: int|string, cells: array<string, string>, raw: array<string, string>}> line: with the page's name in front when several pages have rows
     *
     * @throws SheetNotRead
     */
    public static function read(string $path): array
    {
        // With the blank rows, so that a row has the same number here as in Excel.
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
        $pages = [];

        try {
            self::assertSize($path);
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                // Who fills in the file does not see a hidden page, so nobody means it.
                if ($sheet->isVisible() && ($rows = self::rows($sheet->getRowIterator())) !== null) {
                    $pages[$sheet->getName()] = $rows;
                }
            }
        } catch (SheetNotRead $e) {
            throw $e;
        } catch (Throwable) {
            // Not an Excel file, a protected one, or a damaged one.
            throw new SheetNotRead('format');
        } finally {
            $reader->close();
        }

        if ($pages === []) {
            throw new SheetNotRead('columns');
        }
        if (array_sum(array_map(count(...), $pages)) > self::MAX_ROWS) {
            throw new SheetNotRead('rows', self::MAX_ROWS);
        }

        $pages = array_filter($pages);

        return count($pages) < 2 ? array_merge(...array_values($pages)) : array_merge(...array_map(
            fn (string $page, array $rows): array => array_map(fn (array $row): array => [...$row, 'line' => "{$page} {$row['line']}"], $rows), array_map(strval(...), array_keys($pages)), $pages,
        ));
    }

    /**
     * An Excel file is a zip, and a small one can unpack to more than the server holds.
     *
     * @throws SheetNotRead
     */
    private static function assertSize(string $path): void
    {
        $zip = new ZipArchive;
        $size = 0;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new SheetNotRead('format');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }
        $zip->close();

        if ($size > self::MAX_UNPACKED) {
            throw new SheetNotRead('format');
        }
    }

    /**
     * @param  iterable<int, Row>  $lines
     * @return list<array{line: int, cells: array<string, string>, raw: array<string, string>}>|null null when this page has no headings of ours
     */
    private static function rows(iterable $lines): ?array
    {
        $columns = null;
        $headings = [];
        $rows = [];
        $blank = 0;
        $isUnder = false;

        foreach ($lines as $line => $row) {
            $cells = array_map(self::text(...), array_slice($row->cells, 0, self::MAX_COLUMNS));

            if ($columns === null) {
                $found = array_map(Columns::named(...), $cells);

                if (in_array('certificate_no', $found, true) && count(array_unique(array_filter($found))) >= 3) {
                    [$columns, $headings] = [self::spread($found, $cells), $cells];
                } elseif ($line >= self::HEADINGS_WITHIN) {
                    return null;
                }

                continue;
            }

            if (implode('', $cells) === '') {
                if (++$blank >= self::BLANK_ROWS) {
                    break;
                }

                continue;
            }

            $blank = 0;

            // Headings on two lines: "weight" over "litres" and "tons".
            if ($rows === [] && ! $isUnder && ($under = self::under($cells, $columns)) !== []) {
                [$columns, $headings, $isUnder] = [$under + $columns, array_intersect_key($cells, $under) + $headings, true];

                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new SheetNotRead('rows', self::MAX_ROWS);
            }

            $rows[] = ['line' => $line, ...self::named($cells, $columns, $headings)];
        }

        return $columns === null ? null : $rows;
    }

    /**
     * The second line of the headings, when it is one: names of columns, and no certificate's number.
     *
     * @param  array<int, string>  $cells
     * @param  array<int, string|null>  $columns
     * @return array<int, string>
     */
    private static function under(array $cells, array $columns): array
    {
        return ($cells[(int) array_search('certificate_no', $columns, true)] ?? '') === '' ? array_filter(array_map(Columns::named(...), $cells)) : [];
    }

    /**
     * "Seals" is often one heading over several columns: the ones without a heading after it are seals too.
     *
     * @param  array<int, string|null>  $found
     * @param  array<int, string>  $headings
     * @return array<int, string|null>
     */
    private static function spread(array $found, array $headings): array
    {
        foreach ($found as $i => $column) {
            if ($column === null && $headings[$i] === '' && ($found[$i - 1] ?? null) === 'seal') {
                $found[$i] = 'seal';
            }
        }

        return $found;
    }

    /**
     * @param  array<int, string>  $cells
     * @param  array<int, string|null>  $columns
     * @param  array<int, string>  $headings
     * @return array{cells: array<string, string>, raw: array<string, string>}
     */
    private static function named(array $cells, array $columns, array $headings): array
    {
        $named = $raw = $ranks = [];

        foreach ($cells as $i => $text) {
            if ($text === '') {
                continue;
            }

            $raw[($headings[$i] ?? '') ?: ($columns[$i] ?? null ? "{$columns[$i]} {$i}" : "# {$i}")] = mb_substr($text, 0, 190);

            if ($column = $columns[$i] ?? null) {
                $text = self::moment($column, $text);
                $rank = Columns::rank($headings[$i] ?? '');

                // Seals have several columns. Of two for the same thing, tons and kilograms or gross and net, one counts.
                if ($column === 'seal') {
                    $named[$column] = trim(($named[$column] ?? '')." {$text}");
                } elseif ($rank < ($ranks[$column] ?? PHP_INT_MAX) || ! isset($named[$column])) {
                    [$named[$column], $ranks[$column]] = [$text, $rank];
                }
            }
        }

        return ['cells' => $named, 'raw' => $raw];
    }

    /** A date in a cell without a date's format is Excel's count of days since 1900; a time is a part of a day. */
    private static function moment(string $column, string $text): string
    {
        if (! in_array($column, ['issued_on', 'left_at'], true) || ! is_numeric($text)) {
            return $text;
        }

        $count = (float) $text;
        $time = gmdate('H:i', (int) round(fmod($count, 1) * 86400));

        return match (true) {
            $count > 0 && $count < 1 => $time,
            // 2009 to 2064: anything else is a number that got into this column.
            $count >= 40000 && $count < 60000 => gmdate('Y-m-d', ((int) $count - 25569) * 86400).($time === '00:00' ? '' : " {$time}"),
            default => $text,
        };
    }

    private static function text(Cell $cell): string
    {
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();

        return trim(match (true) {
            // A time without a day counts from Excel's first one: in 1899, or 1904 in files from a Mac.
            $value instanceof DateTimeInterface => $value->format(match (true) {
                (int) $value->format('Y') < 1905 => 'H:i',
                $value->format('H:i') === '00:00' => 'Y-m-d',
                default => 'Y-m-d H:i',
            }),
            $value instanceof DateInterval => $value->format('%H:%I'),
            is_float($value) => rtrim(rtrim(number_format($value, 5, '.', ''), '0'), '.'),
            default => (string) $value,
        });
    }
}
