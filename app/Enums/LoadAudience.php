<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LoadAudience: string implements HasLabel
{
    case All = 'all';
    case Chosen = 'chosen';

    public function getLabel(): string
    {
        return __("loads.audience.{$this->value}");
    }
}
