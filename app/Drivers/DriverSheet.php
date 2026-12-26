<?php

namespace App\Drivers;

use App\Enums\TruckOwnership;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Models\PermitList;
use App\Models\PermitName;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The drivers of a load as an Excel file for the factory, which asks for their security permit
 * (التصريح الأمني) with it: a row for each driver, and the rows of استمارة السائق as columns, in the
 * paper's own order and words (ADR 0029). It holds ID numbers, so every driver in it is logged.
 */
final class DriverSheet
{
    /** The rows of the paper (reader/sarh_reader/papers.py, DriverForm). */
    public const FORM = [
        'full_name', 'birth_date', 'birth_place', 'governorate', 'neighbourhood', 'address', 'ration_card_no', 'national_id', 'national_id_issuer', 'civil_register',
        'mother_name', 'wife_name', 'plate_number', 'plate_letter', 'plate_region_code', 'make', 'colour', 'model_year', 'owner_name', 'chassis_no', 'registration_no',
        'registration_expires_on', 'phone', 'residence_address', 'residence_card_no', 'residence_card_issuer',
    ];

    private const WIDE = ['company', 'full_name', 'address', 'neighbourhood', 'mother_name', 'wife_name', 'owner_name', 'residence_address', 'chassis_no'];

    /** @return array<string, string> column => heading, as on the paper */
    public static function columns(?string $locale = null): array
    {
        return array_combine(self::FORM, array_map(fn (string $column): string => __("driver_sheet.columns.{$column}", [], $locale), self::FORM));
    }

    /**
     * @param  Collection<int, Driver>  $drivers
     * @param  list<string>  $columns  which of FORM; the number of the row and the company are always there
     * @param  string  $company  the one they load for
     */
    public static function download(Collection $drivers, array $columns, string $company, User $by): StreamedResponse
    {
        $columns = array_values(array_intersect(self::FORM, $columns));
        $drivers->loadMissing(['user', 'vehicle', 'organization', 'privateDetails']);
        $drivers->each(fn (Driver $driver) => activity('drivers')->performedOn($driver)->causedBy($by)
            ->withProperties(['columns' => $columns, 'company' => $company])->event('exported_private')->log('exported_private'));

        return self::file($drivers->map(fn (Driver $driver): array => self::row($driver, $columns))->values()->all(), $columns, $company);
    }

    /** Everyone in a برقية, with the form as the trader sent it. */
    public static function permit(PermitList $list, User $by): StreamedResponse
    {
        $names = $list->names()->whereNull('refused_at')->orderBy('id')->get();
        activity('permits')->performedOn($list)->causedBy($by)->withProperties(['names' => $names->count()])->event('exported_private')->log('exported_private');

        return self::file($names->map(fn (PermitName $name): array => array_map(fn (string $column): string => $name->details[$column] ?? '', self::FORM))->values()->all(), self::FORM, $list->company('ar'), $list->reference);
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<string>  $columns
     */
    private static function file(array $rows, array $columns, string $company, string $name = 'drivers'): StreamedResponse
    {
        $headings = [__('driver_sheet.columns.row', [], 'ar'), __('driver_sheet.columns.company', [], 'ar'), ...array_values(array_intersect_key(self::columns('ar'), array_flip($columns)))];
        $name .= '-'.now((string) config('sarh.display_timezone'))->format('Y-m-d-Hi').'.xlsx';

        return response()->streamDownload(function () use ($rows, $columns, $company, $headings): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $sheet = $writer->getCurrentSheet();
            $sheet->setName(__('driver_sheet.name', [], 'ar'));
            $sheet->setSheetView((new SheetView)->withRightToLeft(true)->withFreezeRow(2));
            $sheet->setColumnWidthForRange(18, 1, count($headings));
            $sheet->setColumnWidth(6, 1);

            foreach (['row', 'company', ...$columns] as $i => $column) {
                if (in_array($column, self::WIDE, true)) {
                    $sheet->setColumnWidth(30, $i + 1);
                }
            }

            $writer->addRow(Row::fromValuesWithStyle($headings, new Style(fontBold: true)));
            // Text, so that Excel keeps every digit of an ID and the zeros in front, and nothing typed is a formula.
            foreach ($rows as $i => $row) {
                $writer->addRow(Row::fromValuesWithStyle([$i + 1, $company, ...$row], new Style(format: '@'), detectFormulas: false));
            }
            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function row(Driver $driver, array $columns): array
    {
        $truck = $driver->vehicle;
        $private = $driver->privateDetails;

        return array_map(fn (string $column): string => (string) match ($column) {
            'full_name', 'birth_place' => $driver->getAttribute($column),
            'birth_date' => $driver->birth_date?->format('Y-m-d'),
            'governorate' => $driver->governorate ? __("logistics.governorates.{$driver->governorate->value}", [], 'ar') : null,
            'registration_expires_on' => $truck?->registration_expires_on?->format('Y-m-d'),
            // The paper always names the owner; the file keeps the name only when it is someone else's.
            'owner_name' => match ($truck?->ownership) {
                null => null,
                TruckOwnership::Driver => $driver->full_name,
                TruckOwnership::Company => $driver->organization?->name,
                TruckOwnership::Other => $truck->owner_name,
            },
            'phone' => $private?->getAttribute('form_phone') ?: Phone::international((string) $driver->user->phone_e164),
            'plate_number', 'plate_letter', 'plate_region_code', 'make', 'colour', 'model_year', 'chassis_no', 'registration_no' => $truck?->getAttribute($column),
            default => in_array($column, DriverPrivateDetail::FIELDS, true) ? $private?->getAttribute($column) : null,
        }, $columns);
    }

    /**
     * What the factory would ask for because the file does not have it. Not everyone is married, and a
     * Syrian plate and address have no governorate.
     *
     * @return list<string> of FORM
     */
    public static function gaps(Driver $driver): array
    {
        $needed = array_values(array_diff(self::FORM, ['wife_name', ...$driver->country_iso3 === HomeCountry::IRAQ ? [] : ['governorate', 'plate_letter', 'plate_region_code', 'ration_card_no']]));

        return array_keys(array_filter(array_combine($needed, self::row($driver, $needed)), blank(...)));
    }
}
