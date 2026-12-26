<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Who brings the trucks of an order (ADR 0030). A trader who does also pays their drivers. */
enum TrucksBy: string implements HasLabel
{
    case Us = 'us';
    case Trader = 'trader';

    public function getLabel(): string
    {
        return __("permits.trucks_by.{$this->value}");
    }
}
