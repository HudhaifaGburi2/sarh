<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Per-product colour theme; matches the data-product themes in tokens.css. */
enum ProductColor: string implements HasLabel
{
    case Bitumen = 'bitumen';
    case Sulfur = 'sulfur';
    case Energy = 'energy';
    case Custom = 'custom';

    public function getLabel(): string
    {
        return __("catalogue.product_color.{$this->value}");
    }
}
