<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CertificateStatus: string implements HasColor, HasLabel
{
    /** Something does not fit, or nobody but the driver's photo says it: a person decides. */
    case NeedsReview = 'needs_review';
    case Confirmed = 'confirmed';
    case Void = 'void';

    public function getLabel(): string
    {
        return __("certificates.status.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NeedsReview => 'warning',
            self::Confirmed => 'success',
            self::Void => 'gray',
        };
    }
}
