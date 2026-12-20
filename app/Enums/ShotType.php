<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a gallery photo shows; the gallery filters by it. */
enum ShotType: string implements HasLabel
{
    case Product = 'product';
    case Packing = 'packing';
    case Loading = 'loading';
    case Lab = 'lab';
    case Storage = 'storage';

    public function getLabel(): string
    {
        return __("catalogue.shot_type.{$this->value}");
    }
}
