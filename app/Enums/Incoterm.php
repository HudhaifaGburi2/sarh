<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Delivery terms offered on the quote form (Incoterms 2020 codes, always shown in Latin). */
enum Incoterm: string implements HasLabel
{
    case Exw = 'EXW';
    case Fca = 'FCA';
    case Fob = 'FOB';
    case Cfr = 'CFR';
    case Cif = 'CIF';
    case Cpt = 'CPT';
    case Dap = 'DAP';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function description(): string
    {
        return __('quote.incoterm.'.$this->value);
    }
}
