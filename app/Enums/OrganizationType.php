<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrganizationType: string implements HasColor, HasLabel
{
    case Merchant = 'merchant';
    case Manufacturer = 'manufacturer';
    case Carrier = 'carrier';
    case Broker = 'broker';                     // clears trucks through customs (المخلّص الكمركي)

    /** Ends the code of its account in an address, as k7m4q9tzw2b (ADR 0032). It only tells people what they look at: nothing opens because of it. */
    public function letter(): string
    {
        return match ($this) {
            self::Merchant => 'c',
            self::Manufacturer => 'f',
            self::Carrier => 't',
            self::Broker => 'b',
        };
    }

    public function getLabel(): string
    {
        return __("logistics.organization_type.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Merchant => 'info',
            self::Manufacturer => 'warning',
            self::Carrier => 'success',
            self::Broker => 'gray',
        };
    }
}
