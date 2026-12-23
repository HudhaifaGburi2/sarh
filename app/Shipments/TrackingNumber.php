<?php

namespace App\Shipments;

/** SH-261208-7K4Q: the day in Baghdad, then four random signs without 0/O and 1/I/L. */
final class TrackingNumber
{
    private const SIGNS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public static function make(): string
    {
        $random = '';
        for ($i = 0; $i < 4; $i++) {
            $random .= self::SIGNS[random_int(0, strlen(self::SIGNS) - 1)];
        }

        return 'SH-'.now((string) config('sarh.display_timezone'))->format('ymd').'-'.$random;
    }
}
