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

    /** Other headings seen or likely for the same column, besides our own. */
    private const ALSO = [
        'certificate_no' => ['البوجر', 'بوجر', 'رقم الشهادة', 'رقم الوصل', 'certificate number', 'certificate no'],
        'issued_on' => ['التاريخ', 'تاريخ', 'تاريخ التحميل', 'date', 'certificate date'],
        'driver_name' => ['السائق', 'اسم السايق', 'driver', 'driver name'],
        'plate' => ['السيارة', 'رقم العجلة', 'رقم المركبة', 'رقم الشاحنة', 'truck number', 'plate', 'plate number'],
        'region' => ['عائدية', 'المحافظة', 'عائدية السيارة'],
        'volume' => ['وزن باللتر', 'الوزن باللتر', 'الوزن بالتر', 'اللترات', 'لتر', 'الحجم', 'الحجم باللتر', 'litres', 'liters', 'volume'],
        'weight' => ['الوزن بالطن', 'الوزن', 'الوزن الصافي', 'طن', 'الوزن بالكيلو', 'وزن بالكيلو', 'tons', 'net weight', 'weight'],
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
        $heading = PersonName::plain($heading);

        if ($heading === '') {
            return null;
        }
        // One column with all numbers, or one for each seal.
        if (preg_match('/سيل|seal/u', $heading)) {
            return 'seal';
        }

        foreach (__('certificates.sheet.columns', [], 'ar') as $key => $ours) {
            if (in_array($heading, array_map(PersonName::plain(...), [$ours, ...self::ALSO[$key] ?? []]), true)) {
                return $key;
            }
        }

        return null;
    }
}
