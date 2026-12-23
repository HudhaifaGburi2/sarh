<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Out of a country, through it, or into it: each is a declaration of its own. */
enum CustomsDirection: string implements HasLabel
{
    case Export = 'export';
    case Transit = 'transit';
    case Import = 'import';

    public function getLabel(): string
    {
        return __("customs.direction.{$this->value}");
    }
}
