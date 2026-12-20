<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Groups rows in the spec table. */
enum SpecGroup: string implements HasLabel
{
    case Physical = 'physical';
    case Thermal = 'thermal';
    case Composition = 'composition';
    case Logistics = 'logistics';

    public function getLabel(): string
    {
        return __("catalogue.spec_group.{$this->value}");
    }
}
