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
