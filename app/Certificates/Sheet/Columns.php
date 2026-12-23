<?php

namespace App\Certificates\Sheet;

use App\Support\PersonName;

/**
 * The columns of the manufacturers' sheet. Ours carries them all; theirs may put them in another
 * order, name them a little differently and add columns of their own.
 */
final class Columns
{
    public const SEALS = 4;

    /** What the manufacturer fills in; the other columns we send filled. */
    public const THEIRS = ['certificate_no', 'issued_on', 'volume', 'weight', 'seal', 'left_at'];

    /** Other headings seen or likely for the same column, besides our own. When a file has two of them, the first here counts. */
    private const ALSO = [
        'certificate_no' => ['رقم بوجر', 'البوجر', 'بوجر', 'رقم الشهادة', 'رقم الوصل', 'certificate number', 'certificate no'],
        'issued_on' => ['التاريخ', 'تأريخ', 'تاريخ', 'تاريخ التحميل', 'date', 'certificate date'],
        'driver_name' => ['السائق', 'اسم السايق', 'driver', 'driver name'],
        'plate' => ['السيارة', 'رقم اللوحة', 'رقم العجلة', 'رقم المركبة', 'رقم الشاحنة', 'truck number', 'plate', 'plate number'],
        'region' => ['عائدية', 'المحافظة', 'عائدية السيارة'],
        'volume' => ['وزن باللتر', 'الوزن باللتر', 'الوزن بالتر', 'اللترات', 'لتر', 'الكمية باللتر', 'الكمية بالتر', 'الحجم', 'الحجم باللتر', 'litres', 'liters', 'volume'],
        'weight' => ['الوزن الصافي', 'net weight', 'الوزن بالطن', 'الوزن بالكيلو', 'وزن بالكيلو', 'الوزن بالكغم', 'وزن بالكغم', 'الوزن كغم', 'الوزن طن', 'الوزن الصافي بالطن', 'الوزن الصافي بالكغم', 'الوزن الصافي طن', 'الوزن الصافي كغم', 'الوزن', 'طن', 'tons', 'weight'],
        'product' => ['نوع المنتج', 'المنتوج', 'المنتج', 'المادة', 'نوع المادة', 'product'],
        'consignee' => ['الجهة المرسل اليها', 'المرسل اليه', 'الجهة', 'جهة الارسال', 'consignee'],
        'left_at' => ['المغادرة', 'وقت الخروج', 'ساعة المغادرة', 'left at'],
        'tracking' => ['رقم التتبع', 'tracking', 'tracking number', 'shipment number'],
    ];

    /** @return list<string> our headings, in the order of the manufacturers' own sheet */
    public static function headings(): array
    {
        $headings = [];

        foreach (__('certificates.sheet.columns', [], 'ar') as $key => $heading) {
            for ($n = 1; $n <= ($key === 'seal' ? self::SEALS : 1); $n++) {
                $headings[] = str_replace(':n', (string) $n, $heading);
            }
        }

        return $headings;
    }

    /** The column a heading stands for, or null for one of their own. */
    public static function named(string $heading): ?string
    {
        return self::find($heading)[0] ?? null;
    }

    /** Which of two headings for the same column counts: the lower one, and net weight before any other. */
    public static function rank(string $heading): int
    {
        [$key, $place] = self::find($heading) ?? [null, PHP_INT_MAX];

        return $key === 'weight' && preg_match('/صافي|net/u', PersonName::plain($heading)) ? -1 : $place;
    }

    /** @return array{string, int}|null the column, and the heading's place among its names */
    private static function find(string $heading): ?array
    {
        $heading = PersonName::plain($heading);

        if ($heading === '') {
            return null;
        }
        // One column with all numbers, or one for each seal. How many there are is no number of a seal.
        if (! str_contains($heading, 'عدد') && preg_match('/سيل|اختام|(^| )(ال)?ختم( |$)|seal/u', $heading)) {
            return ['seal', 0];
        }

        foreach (__('certificates.sheet.columns', [], 'ar') as $key => $ours) {
            $place = array_search($heading, array_map(PersonName::plain(...), [$ours, ...self::ALSO[$key] ?? []]), true);

            if ($place !== false) {
                return [$key, (int) $place];
            }
        }

        return null;
    }
}
