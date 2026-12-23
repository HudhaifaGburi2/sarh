<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a driver was paid, or wants to be. */
enum PaymentMethod: string implements HasLabel
{
    case Cash = 'cash';
    case Transfer = 'transfer';     // حوالة, through an exchange office
    case Card = 'card';
    case Bank = 'bank';

    public function getLabel(): string
    {
        return __("pay.method.{$this->value}");
    }

    /** It needs a number: of a card or of an account. */
    public function isNumbered(): bool
    {
        return in_array($this, [self::Card, self::Bank], true);
    }
}
