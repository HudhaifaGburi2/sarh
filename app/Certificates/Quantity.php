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
        // A unit after the number, or a word before it, changes nothing. The 3 of "m3" is no amount.
        $text = (string) preg_replace('/(?<!\p{L})[mم]\s*3(?!\d)/iu', '', Digits::latin((string) $written));
        // Written twice, "34.81 (34810)", it must be the same amount. Two different ones are not for us to choose from.
        preg_match_all('/\d{1,3}(?: \d{3})+(?!\d)|\d[\d.,]*/', (string) preg_replace('/\s/u', ' ', $text), $found);
        $amounts = array_unique(array_map(self::amount(...), $found[0]));

        return count($amounts) === 1 ? $amounts[0] : null;
    }

    private static function amount(string $written): ?int
    {
        // "34,81": a comma with no thousand after it is a decimal point.
        $value = Digits::number((string) preg_replace('/^(\d+),(\d{1,2})$/', '$1.$2', rtrim($written, '.,')));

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
