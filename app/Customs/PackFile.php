<?php

namespace App\Customs;

use App\Models\CustomsClearance;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/** A truck's customs file as one ZIP: a sheet with everything to declare, and the papers, numbered. */
final class PackFile
{
    public static function download(CustomsClearance $clearance, Pack $pack, string $locale, bool $withDriver): BinaryFileResponse
    {
        return response()->download(self::make($clearance, $pack, $locale, $withDriver), "{$clearance->shipment->tracking_no}-customs.zip", [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex',
        ])->deleteFileAfterSend();
    }

    /** @return string the path of a temporary file */
    private static function make(CustomsClearance $clearance, Pack $pack, string $locale, bool $withDriver): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'customs');
        $sheet = $path.'.xlsx';
        self::sheet($sheet, $clearance, $pack, $locale, $withDriver);

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFile($sheet, '00-declaration.xlsx');
        $number = 0;

        foreach ($pack->items as $item) {
            foreach ($item->files as $file) {
                $name = sprintf('%02d-%s.%s', ++$number, str_replace('_', '-', $item->kind->value), pathinfo($file->file_name, PATHINFO_EXTENSION));
                $zip->addFromString($name, (string) Storage::disk($file->disk)->get($file->getPathRelativeToRoot()));
            }
        }

        $zip->close();
        unlink($sheet);

        return $path;
    }

    private static function sheet(string $path, CustomsClearance $clearance, Pack $pack, string $locale, bool $withDriver): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName(__('customs.sheet.name', [], $locale));
        $sheet->setSheetView((new SheetView)->withRightToLeft($locale === 'ar'));
        $sheet->setColumnWidth(32, 1);
        $sheet->setColumnWidth(60, 2);
        // As text: a seal or a plate keeps its zeros, and nothing is taken for a formula.
        [$bold, $plain] = [new Style(fontBold: true), new Style(format: '@')];
        $row = fn (string $label, string|int|null $value) => $writer->addRow(Row::fromValuesWithStyles([$label, $value], [$bold, is_int($value) ? new Style(format: '#,##0') : $plain], detectFormulas: false));

        foreach (Declaration::of($clearance, $locale, $withDriver) as $field => $value) {
            $row(__("customs.declare.{$field}", [], $locale), is_array($value) ? implode(', ', $value) : $value);
        }

        $row('', null);
        $row(__('customs.sheet.papers', [], $locale), null);
        foreach ($pack->items as $item) {
            // "Included" only when the ZIP has a file of it.
            $state = match (true) {
                $item->files !== [] => 'sheet.there', $item->isKnown => 'pack.known', default => 'sheet.missing'
            };
            $row($item->kind->label($locale), implode(' · ', array_filter([$item->number, __("customs.{$state}", [], $locale)])));
        }

        $writer->close();
    }
}
