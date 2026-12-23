<?php

namespace App\Enums;

/** What does not fit on a certificate. Some can be accepted by a person who looked; some never. */
enum CertificateProblem: string
{
    case NumberMissing = 'number_missing';
    case NumberUsed = 'number_used';
    case DateMissing = 'date_missing';
    case DateFuture = 'date_future';
    case DateEarly = 'date_early';
    case WeightMissing = 'weight_missing';
    case WeightFar = 'weight_far';
    case Density = 'density';
    case OverTank = 'over_tank';
    case Driver = 'driver';
    case Plate = 'plate';
    case Product = 'product';
    case SealsMissing = 'seals_missing';
    case SealsRepeated = 'seals_repeated';
    case SealUsed = 'seal_used';
    /** The driver's photo says something else than the manufacturer's row. */
    case PhotoDiffers = 'photo_differs';
    /** Part of the photo could not be read with certainty. */
    case PhotoUnclear = 'photo_unclear';

    /** Must be put right: without these the certificate is worth nothing, or is someone else's. */
    public function isBlocking(): bool
    {
        return in_array($this, [self::NumberMissing, self::NumberUsed, self::DateMissing, self::DateFuture, self::WeightMissing, self::SealsRepeated, self::SealUsed], true);
    }

    public function label(?string $locale = null): string
    {
        return __("certificates.problem.{$this->value}", [], $locale);
    }
}
