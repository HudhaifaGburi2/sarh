<?php

namespace App\Permits;

use App\Certificates\Sheet\SheetNotRead;
use App\Certificates\Sheet\SheetReader;
use App\Support\Digits;
use App\Support\TypedDate;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/** Reads the Excel file in which a trader sends drivers: a row for each, with the rows of استمارة السائق as columns. */
final class TraderFile
{
    /** A title or a logo may stand above the headings. */
    private const HEADINGS_WITHIN = 15;

    private const CODES = ['national_id', 'ration_card_no', 'residence_card_no', 'plate_number', 'plate_region_code', 'chassis_no', 'registration_no', 'model_year'];

    private const DATES = ['birth_date', 'registration_expires_on'];

    /**
     * @return list<array<string, string>> DriverSheet::FORM => what is written
     *
     * @throws SheetNotRead
     */
    public static function read(string $path): array
    {
        $reader = new Reader;
        $drivers = [];
        $found = false;

        try {
            SheetReader::assertSize($path);
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                $columns = null;

                foreach ($sheet->isVisible() ? $sheet->getRowIterator() : [] as $line => $row) {
                    $cells = array_map(SheetReader::text(...), $row->cells);

                    if ($columns === null) {
                        $names = array_map(FormColumns::named(...), $cells);

                        if (in_array('full_name', $names, true) && count(array_unique(array_filter($names))) >= 3) {
                            [$columns, $found] = [array_filter($names), true];
                        } elseif ($line >= self::HEADINGS_WITHIN) {
                            break;
                        }

                        continue;
                    }

                    if ($driver = self::driver($cells, $columns)) {
                        $drivers[] = $driver;
                    }
                    if (count($drivers) > SheetReader::MAX_ROWS) {
                        throw new SheetNotRead('rows', SheetReader::MAX_ROWS);
                    }
                }
            }
        } catch (SheetNotRead $e) {
            throw $e;
        } catch (Throwable) {
            throw new SheetNotRead('format');
        } finally {
            $reader->close();
        }

        return $found ? $drivers : throw new SheetNotRead('driver_columns');
    }

    /**
     * @param  array<int, string>  $cells
     * @param  array<int, string>  $columns
     * @return array<string, string>|null null for a row without a name: a total, a signature
     */
    private static function driver(array $cells, array $columns): ?array
    {
        $driver = [];

        foreach ($columns as $i => $column) {
            $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $cells[$i] ?? '')), 0, 190);

            // Of two columns with the same heading the first that is filled counts.
            if ($text !== '' && ! isset($driver[$column])) {
                $driver[$column] = match (true) {
                    in_array($column, self::DATES, true) => self::date($text),
                    in_array($column, self::CODES, true) => mb_strtoupper((string) preg_replace('/\s/u', '', Digits::latin($text))),
                    $column === 'phone' => Digits::latin($text),
                    default => $text,
                };
            }
        }

        return isset($driver['full_name']) ? self::plate($driver) : null;
    }

    /**
     * The whole plate in one cell, as it stands on the truck: "12345 ب 22".
     *
     * @param  array<string, string>  $driver
     * @return array<string, string>
     */
    private static function plate(array $driver): array
    {
        return ! isset($driver['plate_letter']) && preg_match('/^(\d{1,7})[^\p{L}\d]*(\p{L}{1,3})[^\p{L}\d]*(1[1-9]|2\d)$/u', $driver['plate_number'] ?? '', $is)
            ? [...$driver, 'plate_number' => $is[1], 'plate_letter' => $is[2], 'plate_region_code' => $driver['plate_region_code'] ?? $is[3]] : $driver;
    }

    /** A date without a date's format is Excel's count of days since 1900. What we cannot read stays as it was written. */
    private static function date(string $text): string
    {
        return is_numeric($text) && $text > 7000 && $text < 60000 ? gmdate('Y-m-d', ((int) $text - 25569) * 86400) : TypedDate::parse($text) ?? $text;
    }
}
