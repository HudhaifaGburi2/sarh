<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a driver was paid. */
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
}
