<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** How a trip's fee stands. */
enum PayState: string implements HasColor, HasLabel
{
    case None = 'none';     // no fee was set, or the trip was cancelled with nothing paid
    case Later = 'later';   // the trip is still running
    case Due = 'due';
    case Part = 'part';
    case Paid = 'paid';

    public function getLabel(): string
    {
        return __("pay.state.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::None, self::Later => 'gray',
            self::Due, self::Part => 'warning',
            self::Paid => 'success',
        };
    }
}
