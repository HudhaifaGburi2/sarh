<?php

namespace App\Support;

/** Arabic-Indic (٠–٩), Persian (۰–۹), Hindi, Bengali, Thai and wide digits, and the Arabic separators, to Latin. */
final class Digits
{
    private const MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4', '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9',
        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        '๐' => '0', '๑' => '1', '๒' => '2', '๓' => '3', '๔' => '4', '๕' => '5', '๖' => '6', '๗' => '7', '๘' => '8', '๙' => '9',
        '０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4', '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9',
        '٫' => '.', '٬' => ',', '،' => ',',
    ];

    public static function latin(string $value): string
    {
        return strtr($value, self::MAP);
    }

    /**
     * "5,000" or "٥٬٠٠٠" to "5000". Anything else keeps its commas, for the validator to refuse:
     * "12,50" can mean 12.50, and must never become 1250.
     */
    public static function number(string $value): string
    {
        $value = str_replace([' ', "\u{00A0}"], '', self::latin(trim($value)));

        return preg_match('/^-?[1-9]\d{0,2}(,\d{3})+(\.\d*)?$/', $value) ? str_replace(',', '', $value) : $value;
    }
}
