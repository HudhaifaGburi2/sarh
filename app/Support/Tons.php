<?php

namespace App\Support;

/**
 * An amount of tons the way people write it in a chat: "500", "٥٠٠ طن متري", "about 1,000 tons", "ألف طن".
 * Two amounts, a range, or another measure (drums, trucks, kilograms) is no amount of tons: null, never a guess.
 */
final class Tons
{
    private const MAX = 10_000_000;

    /** Stands where a word was taken out, so that numbers on both sides of it are never read as one. */
    private const GAP = '|';

    private const UNITS = ['طن', 'طنا', 'اطنان', 'تەن', 'تۆن', 'ton', 'tons', 'tonne', 'tonnes', 'mt', 't', '公吨', '吨', 'टन', 'টন', 'ตัน', 'tấn', 'тонн', 'тонна', 'тонны', 'т'];

    /** Only after a unit: "500 متر" is not tons. */
    private const METRIC = ['متري', 'متريه', 'مترية', 'مەتری', 'metric'];

    /** Words that change nothing about the amount. */
    private const AROUND = [
        'حوالي', 'تقريبا', 'نحو', 'بحدود', 'قرابه', 'اريد', 'نريد', 'احتاج', 'نحتاج', 'محتاج', 'محتاجين', 'فقط', 'الكميه', 'كميه', 'من', 'بيتومين', 'البيتومين', 'كبريت', 'الكبريت',
        'about', 'around', 'approx', 'approximately', 'i', 'we', 'need', 'want', 'only', 'of', 'quantity', 'bitumen', 'sulfur', 'sulphur', '~', ':',
    ];

    private const THOUSAND = ['الف', 'الاف', 'هەزار', 'thousand', 'k'];

    private const HUNDRED = ['ميه', 'مئه', 'مايه', 'مائه'];

    private const WORDS = [
        'طن واحد' => 1, 'طنين' => 2, 'طنان' => 2, 'one' => 1, 'مئتين' => 200, 'مئتان' => 200, 'ميتين' => 200, 'مائتين' => 200, 'مائتان' => 200, 'الفين' => 2000, 'الفان' => 2000,
    ];

    private const TIMES_HUNDRED = ['ثلاث' => 3, 'ثلث' => 3, 'اربع' => 4, 'خمس' => 5, 'ست' => 6, 'سبع' => 7, 'ثمان' => 8, 'ثماني' => 8, 'تسع' => 9];

    public static function read(string $text): ?string
    {
        $plain = self::plain($text);

        if (isset(self::WORDS[$plain])) {
            return (string) self::WORDS[$plain];
        }

        $words = explode(' ', $plain);
        $kept = [];

        foreach ($words as $at => $word) {
            $before = $words[$at - 1] ?? '';
            $after = $words[$at + 1] ?? '';
            $isMetric = in_array($word, self::METRIC, true) && (in_array($before, self::UNITS, true) || in_array($after, self::UNITS, true));
            $kept[] = $isMetric || in_array($word, self::UNITS, true) || in_array($word, self::AROUND, true) ? self::GAP : $word;
        }

        $number = self::number(trim(implode(' ', $kept), ' '.self::GAP));

        return $number !== null && preg_match('/^\d{1,8}(\.\d{1,2})?$/', $number) && $number > 0 && $number <= self::MAX ? $number : null;
    }

    private static function number(string $text): ?string
    {
        $words = self::WORDS + array_fill_keys(self::THOUSAND, 1000) + array_fill_keys(self::HUNDRED, 100);

        foreach (self::TIMES_HUNDRED as $word => $times) {
            foreach (self::HUNDRED as $hundred) {
                $words[$word.$hundred] = $words["{$word} {$hundred}"] = $times * 100;
            }
        }

        if (isset($words[$text])) {
            return (string) $words[$text];
        }

        // "5 آلاف", "1k": whole thousands only.
        if (preg_match('/^(\d{1,5}) (\S+)$/u', $text, $found) && in_array($found[2], self::THOUSAND, true)) {
            return (string) ((int) $found[1] * 1000);
        }

        // Spaces inside a number only divide its thousands.
        return preg_match('/^\S+$|^\d{1,3}( \d{3})+$/', $text) ? Digits::number($text) : null;
    }

    /** Small letters, Latin digits, one spelling for the Arabic letters people mix, and a space between a number and its unit. */
    private static function plain(string $text): string
    {
        $text = mb_strtolower(Digits::latin($text));
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}\x{200E}\x{200F}]/u', '', $text);
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', "\u{00A0}" => ' ']);
        $text = (string) preg_replace(['/(?<=\d)(?=\p{L})|(?<=\p{L})(?=\d)/u', '/([~:])/', '/[.!؟?,]+(?=\s|$)/u'], [' ', ' $1 ', ''], $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
