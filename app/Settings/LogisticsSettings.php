<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** How loads are run, edited in the admin (Settings › Loads and trips). */
class LogisticsSettings extends Settings
{
    /** A full announcement stays on the drivers' screen this long; each load can have its own. */
    public int $show_full_hours;

    /** How long a place that came free is kept for the first driver waiting. */
    public int $offer_minutes;

    /** Giving up a place later than this many hours before loading counts as a late cancellation. */
    public int $late_cancel_hours;

    /** A loaded weight further than this from the planned one is looked at by a person. */
    public int $weight_far_percent;

    /** Less than this missing at the customer is normal for a liquid in a tank. */
    public float $shortage_percent;

    /** A truck on the road that says nothing for this long is shown as late. */
    public int $silent_hours;

    public static function group(): string
    {
        return 'logistics';
    }
}
