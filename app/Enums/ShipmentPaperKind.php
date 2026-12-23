<?php

namespace App\Enums;

/** Papers of a trip that are photographed. The value is also the paper's name in the API and in reader/. */
enum ShipmentPaperKind: string
{
    /** البوجر: the manufacturer's loading certificate. */
    case Certificate = 'certificate';
    /** القبان: the slip of the factory's scale. Its net weight is what was loaded (ADR 0019). */
    case WeighSlip = 'weigh_slip';
    /** The delivery receipt, signed by the customer. People look at it; nothing is read from it. */
    case Receipt = 'receipt';

    /** Sent to the reading provider. */
    public function isRead(): bool
    {
        return $this !== self::Receipt;
    }

    public function label(?string $locale = null): string
    {
        return __("certificates.papers.{$this->value}", [], $locale);
    }
}
