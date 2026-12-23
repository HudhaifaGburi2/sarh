<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a driver's request for a reward stands. */
enum RewardStatus: string implements HasColor, HasLabel
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Given = 'given';
    // The points went back
    case Refused = 'refused';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Requested, self::Approved];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** The driver may change their mind until we said yes. */
    public function canCancel(): bool
    {
        return $this === self::Requested;
    }

    /** As the driver reads it. */
    public function label(): string
    {
        return __("loyalty.app.status.{$this->value}");
    }

    public function getLabel(): string
    {
        return __("loyalty.status.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Requested => 'warning',
            self::Approved => 'info',
            self::Given => 'success',
            self::Refused => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
