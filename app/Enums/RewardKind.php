<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What kind of thing a reward is. */
enum RewardKind: string implements HasLabel
{
    case Cash = 'cash';
    case Fuel = 'fuel';
    case Truck = 'truck';
    case Family = 'family';
    case Travel = 'travel';

    public function getLabel(): string
    {
        return __("loyalty.kind.{$this->value}");
    }

    /** Its picture in the driver app (scripts/build-icons.mjs). */
    public function icon(): string
    {
        return match ($this) {
            self::Cash => 'banknote',
            self::Fuel => 'fuel',
            self::Truck => 'truck',
            self::Family => 'gift',
            self::Travel => 'plane',
        };
    }
}
