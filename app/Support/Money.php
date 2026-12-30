<?php

namespace App\Support;

/** Shows amounts. They are decimal strings: bcmath adds and compares them, never a float. */
final class Money
{
    /** "1,250 USD", without zeros after the point. */
    public static function text(string|float|null $amount, string $currency): string
    {
        return $amount === null ? '' : self::number($amount).' '.$currency;
    }

    /** The same for a line that may be Arabic: kept left to right there (U+2066 … U+2069), so "30 USD" is not torn apart. */
    public static function isolated(string|float|null $amount, string $currency): string
    {
        return $amount === null ? '' : "\u{2066}".self::text($amount, $currency)."\u{2069}";
    }

    public static function number(string|float $amount): string
    {
        $text = number_format((float) $amount, 2);

        return str_ends_with($text, '.00') ? substr($text, 0, -3) : $text;
    }
}
