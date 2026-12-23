<?php

namespace App\Enums;

/** Papers of a trip that are photographed. The value is also the paper's name in the API and in reader/. */
enum ShipmentPaperKind: string
{
    /** البوجر: the manufacturer's loading certificate. */
    case Certificate = 'certificate';

    public function label(?string $locale = null): string
    {
        return __("certificates.papers.{$this->value}", [], $locale);
    }
}
