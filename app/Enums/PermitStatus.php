<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PermitStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';           // the factory has it and submits the names
    case Approved = 'approved';   // the drivers may load until ends_on
    case Ended = 'ended';

    public function getLabel(): string
    {
        return __("permits.status.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Ended => 'gray',
            self::Sent => 'info',
            self::Approved => 'success',
        };
    }
}
