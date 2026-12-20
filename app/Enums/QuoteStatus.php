<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a quotation request stands in the sales pipeline. */
enum QuoteStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case Contacted = 'contacted';
    case OfferSent = 'offer_sent';
    case Won = 'won';
    case Lost = 'lost';
    case Spam = 'spam';

    public function getLabel(): string
    {
        return __("quote.status.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Contacted, self::OfferSent => 'info',
            self::Won => 'success',
            self::Lost => 'gray',
            self::Spam => 'danger',
        };
    }

    /** Still being worked on: new, contacted or offer sent. */
    public function isOpen(): bool
    {
        return in_array($this, [self::New, self::Contacted, self::OfferSent], true);
    }

    /** @return list<self> the columns of the board, in pipeline order (spam is left out) */
    public static function pipeline(): array
    {
        return [self::New, self::Contacted, self::OfferSent, self::Won, self::Lost];
    }
}
