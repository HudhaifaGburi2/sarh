<?php

namespace App\Enums;

/** What does not fit on a weighbridge slip. A person may accept some after a look; some never. */
enum SlipProblem: string
{
    case NetMissing = 'net_missing';
    /** The total less the empty weight is not the net weight: a digit was read or typed wrong. */
    case SumWrong = 'sum_wrong';
    /** The same slip was already given for another trip from this factory. */
    case SlipUsed = 'slip_used';
    case WeightFar = 'weight_far';
    case CertificateDiffers = 'certificate_differs';
    case Driver = 'driver';
    case Plate = 'plate';
    case PhotoUnclear = 'photo_unclear';

    public function isBlocking(): bool
    {
        return in_array($this, [self::NetMissing, self::SumWrong], true);
    }

    public function label(?string $locale = null): string
    {
        return __("weighing.problem.{$this->value}", [], $locale);
    }
}
