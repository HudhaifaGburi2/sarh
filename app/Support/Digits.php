<?php

namespace App\Support;

/** Arabic-Indic (٠–٩) and Persian (۰–۹) digits, and the Arabic separators, to Latin. */
final class Digits
{
    private const MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٫' => '.', '٬' => ',', '،' => ',',
    ];

    public static function latin(string $value): string
    {
        return strtr($value, self::MAP);
    }

    /**
     * "5,000" or "٥٬٠٠٠" to "5000"; anything else is returned trimmed, for the validator to refuse.
     * That goes for "34,5" too: read as 345 it would be ten times what was meant.
     */
    public static function number(string $value): string
    {
        $value = str_replace([' ', "\u{00A0}"], '', self::latin(trim($value)));

        return preg_match('/^-?\d{1,3}(,\d{3})+(\.\d*)?$/', $value) ? str_replace(',', '', $value) : $value;
    }
}
