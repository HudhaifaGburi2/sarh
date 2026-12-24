<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a truck carries: liquids in a tank, or jumbo bags and barrels on a flatbed. */
enum TruckBody: string implements HasLabel
{
    case Tank = 'tank';
    case Flatbed = 'flatbed';

    public function getLabel(): string
    {
        return __("logistics.truck_body.{$this->value}");
    }
}
