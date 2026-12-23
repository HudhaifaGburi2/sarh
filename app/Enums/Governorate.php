<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Iraq's governorates, for a driver's address. */
enum Governorate: string implements HasLabel
{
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
}
