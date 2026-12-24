<?php

namespace App\Support;

/** Arabic names as people write them: with or without hamza, dots on ى and ة, or the last names. */
final class PersonName
{
    /** The same words, or one is the other's beginning with three names or more in common. */
    public static function same(string $one, string $other): bool
    {
        [$one, $other] = [self::words($one), self::words($other)];
        $common = min(count($one), count($other));

        return $common > 0 && array_slice($one, 0, $common) === array_slice($other, 0, $common)
            && (count($one) === count($other) || $common >= 3);
    }

    /** Looser than same(): two names in common, in any place. Lists leave out the father or the last name. */
    public static function alike(string $one, string $other): bool
    {
        [$one, $other] = [self::words($one), self::words($other)];

        return count(array_intersect(array_unique($one), $other)) >= min(2, count($one), count($other));
    }

    /** One spelling for searching and comparing; never shown. */
    public static function plain(string $name): string
    {
        $name = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}\p{Cf}]+/u', '', mb_strtolower($name));
        $name = strtr($name, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ة' => 'ه', 'ؤ' => 'و',
            // The same letters from a Kurdish or Persian keyboard.
            'ی' => 'ي', 'ک' => 'ك', 'ە' => 'ه', 'ہ' => 'ه',
        ]);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name));
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        return array_values(array_filter(explode(' ', self::plain($name)), fn (string $word): bool => $word !== ''));
    }
}
