<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** The customer's preferred way to pay, as asked on the quote form. */
enum PaymentTerms: string implements HasLabel
{
    case LetterOfCredit = 'lc';
    case TelegraphicTransfer = 'tt_advance';
    case CashAgainstDocuments = 'cad';

    public function getLabel(): string
    {
        return __("quote.payment.{$this->value}");
    }
}
