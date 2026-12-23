<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Whose truck it is. A cargo company's driver is paid through the company. */
enum TruckOwnership: string implements HasLabel
{
    case Driver = 'driver';
    case Company = 'company';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("logistics.ownership.{$this->value}");
    }
}
