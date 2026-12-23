<?php

namespace App\Loyalty;

use App\Models\Driver;
use App\Models\LoyaltyEntry;

/** A driver's points: the sum of the lines, never a number of its own. */
final class Points
{
    public static function of(Driver $driver): int
    {
        return (int) LoyaltyEntry::query()->where('driver_id', $driver->id)->sum('points');
    }

    /** "10 points", as the language counts them. */
    public static function text(int $points, ?string $locale = null): string
    {
        return trans_choice('loyalty.count', $points, [], $locale);
    }
}
