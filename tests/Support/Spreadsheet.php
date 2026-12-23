<?php

namespace Tests\Support;

use App\Models\SheetImport;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/** Small Excel files for the tests: written here, and read back as plain rows. */
final class Spreadsheet
{
    /**
     * @param  list<list<mixed>>  $rows
     * @return string its path on the private disk
     */
    public static function store(array $rows, string $path = 'sheets/test.xlsx'): string
    {
        $file = Storage::disk(SheetImport::DISK)->path($path);
        is_dir(dirname($file)) || mkdir(dirname($file), recursive: true);
        $writer = new Writer;
        $writer->openToFile($file);
        // As Excel does it: a cell in which someone types a date gets a date's format.
        $dates = fn (array $row): array => array_map(fn (mixed $value): ?Style => $value instanceof DateTimeInterface ? new Style(format: 'yyyy-mm-dd hh:mm') : null, $row);
        array_map(fn (array $row) => $writer->addRow(Row::fromValuesWithStyles($row, array_filter($dates($row)))), $rows);
        $writer->close();

        return $path;
    }

    /** @return list<list<mixed>> */
    public static function rows(string $contents): array
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $contents);
        $reader = new Reader;
        $reader->open($file);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_values($row->toArray());
            }
        }

        $reader->close();
        unlink($file);

        return $rows;
    }
}
