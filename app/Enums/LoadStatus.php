<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LoadStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Open = 'open';
    case Filled = 'filled';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return __("loads.status.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Scheduled => 'info',
            self::Open => 'success',
            self::Filled => 'warning',
            self::Closed => 'gray',
            self::Cancelled => 'danger',
        };
    }

    /** No driver has seen it yet, so everything can still change. */
    public function isPrivate(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled], true);
    }

    /** Places can be taken, waited for or given back. */
    public function isRunning(): bool
    {
        return in_array($this, [self::Open, self::Filled], true);
    }
}
