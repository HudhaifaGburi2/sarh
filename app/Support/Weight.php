<?php

namespace App\Support;

/** Weights are stored in whole kilograms and shown in tons, as everyone here says them. */
final class Weight
{
    /** 34810 to "34.81"; no zeros after the point. */
    public static function tons(int $kg): string
    {
        return rtrim(rtrim(number_format($kg / 1000, 3), '0'), '.');
    }

    public static function label(?int $kg, ?string $locale = null): string
    {
        return $kg === null ? '' : __('loads.tons', ['tons' => self::tons($kg)], $locale);
    }

    /** "34.81" or "٣٤٫٨١" tons, as typed, to kilograms. */
    public static function kg(string|int|float|null $tons): ?int
    {
        $value = Digits::number((string) $tons);

        return is_numeric($value) ? (int) round((float) $value * 1000) : null;
    }
}
