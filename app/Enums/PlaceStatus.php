<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** A driver's place on a load. The first three are live; the others stay as history. */
enum PlaceStatus: string implements HasColor, HasLabel
{
    case Waiting = 'waiting';
    case Offered = 'offered';      // a place came free and is kept for this driver for a while
    case Taken = 'taken';
    case Left = 'left';            // the driver gave it up
    case Expired = 'expired';      // no answer to the offer, or the load closed first
    case Removed = 'removed';      // by staff, or by the driver's company
    case NoShow = 'no_show';

    public function getLabel(): string
    {
        return __("loads.place_status.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Waiting => 'gray',
            self::Offered => 'info',
            self::Taken => 'success',
            self::Left, self::Expired => 'gray',
            self::Removed => 'warning',
            self::NoShow => 'danger',
        };
    }

    /** @return list<self> */
    public static function live(): array
    {
        return [self::Waiting, self::Offered, self::Taken];
    }

    public function isLive(): bool
    {
        return in_array($this, self::live(), true);
    }
}
