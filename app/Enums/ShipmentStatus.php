<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a trip stands, in the order of the trip. App\Shipments\TripRules says who may move it on. */
enum ShipmentStatus: string implements HasColor, HasLabel
{
    case Planned = 'planned';
    case Assigned = 'assigned';
    case AtLoading = 'at_loading';
    case Loaded = 'loaded';                  // the manufacturer's certificate (بوجر) is confirmed
    case Departed = 'departed';
    case AtBorder = 'at_border';
    case CustomsCleared = 'customs_cleared';
    case InTransit = 'in_transit';           // across the border
    case Arrived = 'arrived';
    case Delivered = 'delivered';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(?string $locale = null): string
    {
        return __("shipments.status.{$this->value}", [], $locale);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned, self::Closed => 'gray',
            self::Assigned, self::AtLoading => 'info',
            self::Loaded, self::Departed, self::AtBorder, self::CustomsCleared, self::InTransit, self::Arrived => 'warning',
            self::Delivered => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** @return list<self> the driver and the truck are busy; the migration's active_* columns say the same */
    public static function live(): array
    {
        return [self::Assigned, self::AtLoading, self::Loaded, self::Departed, self::AtBorder, self::CustomsCleared, self::InTransit, self::Arrived];
    }

    public function isLive(): bool
    {
        return in_array($this, self::live(), true);
    }

    /** Its place in the trip: 0 for planned. */
    public function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    public function isAfter(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    /** The truck has not been loaded, so the trip can still be given up without loss. */
    public function isBeforeLoading(): bool
    {
        return in_array($this, [self::Planned, self::Assigned, self::AtLoading], true);
    }
}
