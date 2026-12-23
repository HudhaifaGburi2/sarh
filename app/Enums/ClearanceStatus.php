<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a truck's customs file stands. App\Customs\MoveClearance says what follows what. */
enum ClearanceStatus: string implements HasColor, HasLabel
{
    case Collecting = 'collecting';             // the papers are being put together
    case Submitted = 'submitted';               // declared, customs are looking at it
    case Query = 'query';                       // customs ask for something
    case Cleared = 'cleared';
    case Rejected = 'rejected';                 // refused; a new declaration can follow
    case Cancelled = 'cancelled';               // the trip was called off, or the file was opened by mistake

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(?string $locale = null): string
    {
        return __("customs.status.{$this->value}", [], $locale);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Collecting, self::Cancelled => 'gray',
            self::Submitted => 'info',
            self::Query => 'warning',
            self::Cleared => 'success',
            self::Rejected => 'danger',
        };
    }

    /** @return list<self> somebody still has to do something */
    public static function open(): array
    {
        return [self::Collecting, self::Submitted, self::Query, self::Rejected];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return list<self> what may follow */
    public function next(): array
    {
        return match ($this) {
            self::Collecting => [self::Submitted, self::Cleared, self::Cancelled],
            self::Submitted => [self::Query, self::Cleared, self::Rejected, self::Cancelled],
            self::Query => [self::Submitted, self::Cleared, self::Rejected, self::Cancelled],
            self::Rejected => [self::Submitted, self::Cleared, self::Cancelled],
            // Pressed by mistake.
            self::Cleared => [self::Submitted],
            // Opened again at the same border.
            self::Cancelled => [self::Collecting],
        };
    }
}
