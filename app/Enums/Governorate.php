<?php

namespace App\Enums;

use App\Support\PersonName;
use Filament\Support\Contracts\HasLabel;

/** Iraq's governorates, for a driver's address. */
enum Governorate: string implements HasLabel
{
    /** Capitals and spellings people write instead of the governorate. */
    private const OTHER_NAMES = [
        'basra' => ['بصرة'], 'nineveh' => ['الموصل', 'موصل'], 'erbil' => ['اربيل', 'هولير'], 'anbar' => ['انبار', 'الرمادي'], 'babil' => ['الحلة'],
        'diyala' => ['بعقوبة'], 'dhi_qar' => ['ذيقار', 'الناصرية'], 'maysan' => ['العمارة'], 'muthanna' => ['السماوة'], 'najaf' => ['نجف'],
        'qadisiyah' => ['الديوانية', 'ديوانية'], 'saladin' => ['تكريت'], 'wasit' => ['الكوت'], 'sulaymaniyah' => ['سليمانية'],
    ];

    case Baghdad = 'baghdad';
    case Basra = 'basra';
    case Nineveh = 'nineveh';
    case Erbil = 'erbil';
    case Sulaymaniyah = 'sulaymaniyah';
    case Duhok = 'duhok';
    case Halabja = 'halabja';
    case Kirkuk = 'kirkuk';
    case Anbar = 'anbar';
    case Babil = 'babil';
    case Diyala = 'diyala';
    case DhiQar = 'dhi_qar';
    case Karbala = 'karbala';
    case Maysan = 'maysan';
    case Muthanna = 'muthanna';
    case Najaf = 'najaf';
    case Qadisiyah = 'qadisiyah';
    case Saladin = 'saladin';
    case Wasit = 'wasit';

    public function getLabel(): string
    {
        return __("logistics.governorates.{$this->value}");
    }

    /**
     * The first governorate named in a line such as "البصرة / حي بغداد": the wider place is
     * written first, and districts and streets often carry another governorate's name.
     */
    public static function fromText(string $text): ?self
    {
        $text = ' '.PersonName::plain($text).' ';
        $found = [];

        foreach (self::cases() as $case) {
            foreach ([__("logistics.governorates.{$case->value}", [], 'ar'), __("logistics.governorates.{$case->value}", [], 'en'), ...self::OTHER_NAMES[$case->value] ?? []] as $name) {
                $at = mb_strpos($text, ' '.PersonName::plain($name).' ');

                if ($at !== false) {
                    $found[$case->value] = min($at, $found[$case->value] ?? $at);
                }
            }
        }

        asort($found);

        return self::tryFrom((string) array_key_first($found));
    }
}
