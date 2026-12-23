<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where a certificate's values come from. */
enum CertificateBasis: string implements HasLabel
{
    /** The manufacturer's own row, from their Excel file or their page. */
    case Manufacturer = 'manufacturer';
    /** Typed by our staff from the paper. */
    case Staff = 'staff';
    /** Read from the driver's photo, and nobody has looked at it. */
    case Photo = 'photo';

    public function getLabel(): string
    {
        return __("certificates.basis.{$this->value}");
    }
}
