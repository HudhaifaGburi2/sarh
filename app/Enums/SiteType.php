<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SiteType: string implements HasColor, HasLabel
{
    case Manufacturer = 'manufacturer';
    case Border = 'border';
    case Port = 'port';
    case Customer = 'customer';
    case Warehouse = 'warehouse';

    public function getLabel(): string
    {
        return __("logistics.site_type.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Manufacturer => 'warning',
            self::Border => 'gray',
            self::Port => 'info',
            self::Customer => 'success',
            self::Warehouse => 'gray',
        };
    }
}
