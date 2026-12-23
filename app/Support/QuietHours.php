<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** The night in Baghdad (config sarh.quiet_hours), when nobody is asked for an answer or sent news. */
final class QuietHours
{
    /** Now, or the morning when it is night. */
    public static function end(): CarbonImmutable
    {
        [$night, $morning] = config('sarh.quiet_hours');
        $local = CarbonImmutable::now((string) config('sarh.display_timezone'));

        return match (true) {
            $local->hour >= $night => $local->addDay()->setTime($morning, 0),
            $local->hour < $morning => $local->setTime($morning, 0),
            default => $local,
        };
    }

    public static function isNow(): bool
    {
        return self::end()->isFuture();
    }
}
