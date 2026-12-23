<?php

namespace App\Certificates;

use App\Support\Digits;

/**
 * Amounts as manufacturers write them. Their column says tons and mostly holds kilograms, so
 * the size of the number decides: no truck carries 1,000 tons, and none leaves with 100 kg.
 */
final class Quantity
{
    /** "34810", "34,810", "34.81" or "34.810" to 34810 kg; null when it can be neither tons nor kilograms. */
    public static function kg(string|int|float|null $written): ?int
    {
        return self::whole($written);
    }

    /** Litres in the same way: under 100 they are cubic metres. */
    public static function litres(string|int|float|null $written): ?int
    {
        return self::whole($written);
    }

    private static function whole(string|int|float|null $written): ?int
    {
        // A unit after the number, or a word before it, changes nothing.
        $text = (string) preg_replace('/[^\d.,]+/u', '', Digits::latin((string) $written));
        // "34,81" is a decimal comma: between thousands there would be three digits.
        $text = (string) preg_replace('/^(\d{1,2}),(\d{1,2})$/', '$1.$2', trim($text, '.,'));
        $value = Digits::number($text);

        if (! is_numeric($value)) {
            return null;
        }

        return match (true) {
            (float) $value > 0 && (float) $value < 100 => (int) round((float) $value * 1000),
            (float) $value >= 1000 && (float) $value < 1000000 => (int) round((float) $value),
            default => null,
        };
    }
}
