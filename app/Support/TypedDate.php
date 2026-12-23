<?php

namespace App\Support;

/** A date as people type it in a message: 5/8/1985, ٥-٨-١٩٨٥, 1985/08/05 (day first, or year first). */
final class TypedDate
{
    /** @return string|null Y-m-d, or null when it is not a real date */
    public static function parse(string $text): ?string
    {
        if (! preg_match('~^\D*(\d{1,4})\s*[/\-.\s\\\\]\s*(\d{1,2})\s*[/\-.\s\\\\]\s*(\d{1,4})\D*$~u', Digits::latin($text), $m)) {
            return null;
        }

        [$year, $month, $day] = strlen($m[1]) === 4 ? [$m[1], $m[2], $m[3]] : [$m[3], $m[2], $m[1]];

        return strlen($year) === 4 && checkdate((int) $month, (int) $day, (int) $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
