<?php

namespace App\Permits;

use App\Drivers\DriverSheet;
use App\Support\PersonName;

/** The headings of a trader's Excel file of drivers. Ours are those of the paper form; theirs may be a little different. */
final class FormColumns
{
    /** Other headings seen or likely for the same row of the form. */
    private const ALSO = [
        'full_name' => ['الاسم', 'الاسم الرباعي', 'اسم السائق', 'اسم السايق', 'السائق', 'الاسم الكامل', 'driver', 'driver name', 'name'],
        'birth_date' => ['تاريخ الميلاد', 'المواليد', 'التولد', 'تولد', 'date of birth'],
        'birth_place' => ['مكان الولادة', 'محل وتاريخ الولادة'],
        'governorate' => ['محافظة السكن'],
        'neighbourhood' => ['المحلة', 'محلة زقاق دار', 'محله زقاق دار'],
        'address' => ['العنوان الكامل'],
        'ration_card_no' => ['البطاقة التموينية', 'رقم التموينية', 'رقم البطاقة التموينيه'],
        'national_id' => ['رقم الهوية', 'رقم الموحدة', 'البطاقة الموحدة', 'رقم البطاقة الوطنية', 'البطاقة الوطنية', 'رقم الهوية الوطنية', 'رقم الهوية الموحدة', 'id number', 'national id'],
        'national_id_issuer' => ['جهة الاصدار', 'جهة اصدار البطاقة الموحدة'],
        'civil_register' => ['السجل', 'السجل والصحيفة', 'رقم السجل'],
        'mother_name' => ['اسم الام', 'اسم الام الثلاثي'],
        'wife_name' => ['اسم الزوجة', 'اسم الزوجة الثلاثي'],
        'plate_number' => ['رقم السيارة', 'رقم اللوحة', 'رقم المركبة', 'رقم الشاحنة', 'رقم العجله', 'plate', 'plate number'],
        'plate_letter' => ['الحرف', 'حرف اللوحة', 'حرف السيارة'],
        'plate_region_code' => ['العائدية', 'عائدية السيارة', 'رمز المحافظة', 'محافظة العجلة'],
        'make' => ['نوع السيارة', 'نوع المركبة', 'النوع', 'الماركة', 'make'],
        'colour' => ['اللون', 'لون السيارة', 'colour', 'color'],
        'model_year' => ['الموديل', 'موديل السيارة', 'سنة الصنع', 'model'],
        'owner_name' => ['اسم المالك', 'مالك العجلة', 'مالك السيارة', 'اسم مالك السيارة'],
        'chassis_no' => ['الشاصي', 'رقم الشاصى', 'رقم الشاسي', 'رقم الشصي', 'chassis'],
        'registration_no' => ['السنوية', 'رقم سنوية السيارة'],
        'registration_expires_on' => ['انتهاء السنوية', 'نفاذ السنوية', 'تاريخ نفاذ السنوية', 'تاريخ انتهاء السنويه'],
        'phone' => ['الهاتف', 'رقم الموبايل', 'الموبايل', 'رقم الجوال', 'رقم هاتف السائق', 'phone', 'mobile'],
        'residence_address' => ['السكن'],
        'residence_card_no' => ['بطاقة السكن'],
        'residence_card_issuer' => ['جهة اصدار السكن'],
    ];

    /** The row of the form a heading stands for, or null for a column of their own. */
    public static function named(string $heading): ?string
    {
        static $known = null;

        if ($known === null) {
            foreach (DriverSheet::FORM as $row) {
                foreach ([__("driver_sheet.columns.{$row}", [], 'ar'), __("driver_sheet.columns.{$row}", [], 'en'), ...self::ALSO[$row]] as $name) {
                    $known[PersonName::plain($name)] ??= $row;
                }
            }
        }

        return $known[PersonName::plain($heading)] ?? null;
    }
}
