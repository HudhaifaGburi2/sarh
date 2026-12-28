<?php

namespace App\Support;

use Collator;
use Locale;
use ResourceBundle;

/**
 * Every current country by its ISO 3166 alpha-3 code (SAU, never KSA), named in Arabic or
 * English. Codes and names come from ICU through PHP's intl extension, so no list is kept
 * in the repository.
 */
final class Countries
{
    /** What people write and ICU does not know. */
    private const ALSO = ['turkey' => 'TUR', 'uae' => 'ARE', 'emirates' => 'ARE', 'ksa' => 'SAU', 'uk' => 'GBR', 'america' => 'USA', 'سورية' => 'SYR', 'سلطنة عمان' => 'OMN', 'أمريكا' => 'USA', 'بريطانيا' => 'GBR', 'كردستان' => 'IRQ', 'کوردستان' => 'IRQ'];

    /** @var array<string, array<string, string>> */
    private static array $names = [];

    /** @return array<string, string> alpha-3 => name, sorted by name for the locale */
    public static function all(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        // Keyed by the resolved locale: once() would key on the argument as passed (null).
        if (! isset(self::$names[$locale])) {
            $names = [];
            foreach (self::alpha2ByAlpha3() as $alpha3 => $alpha2) {
                $names[$alpha3] = Locale::getDisplayRegion("-{$alpha2}", $locale);
            }

            $collator = new Collator($locale);
            uasort($names, fn (string $a, string $b): int => (int) $collator->compare($a, $b));
            self::$names[$locale] = $names;
        }

        return self::$names[$locale];
    }

    public static function name(?string $alpha3, ?string $locale = null): string
    {
        return $alpha3 === null ? '' : (self::all($locale)[$alpha3] ?? $alpha3);
    }

    /**
     * The country someone typed in Arabic or English, also in part ("السعودية"), when only one fits.
     *
     * @param  string|null  $language  another language they may write its whole name in, with or without accents
     */
    public static function find(string $text, ?string $language = null): ?string
    {
        $wanted = PersonName::plain($text);

        if (mb_strlen($wanted) < 2) {
            return null;
        }

        foreach (self::ALSO as $name => $code) {
            if (PersonName::plain($name) === $wanted) {
                return $code;
            }
        }

        if ($language !== null && ! in_array($language, ['ar', 'en'], true)) {
            // The common rules, not the language's own: they take "o" for "ô" in Vietnamese.
            $collator = new Collator('root');
            $collator->setStrength(Collator::PRIMARY);

            foreach (self::all($language) as $code => $name) {
                if ($collator->compare($name, $text) === 0) {
                    return $code;
                }
            }
        }

        $names = [];

        foreach (['ar', 'en'] as $locale) {
            foreach (self::all($locale) as $code => $name) {
                if (($known = PersonName::plain($name)) === $wanted) {
                    return $code;
                }

                $names[] = [$code, $known];
            }
        }

        $found = array_unique(array_column(array_filter($names, fn (array $name): bool => (bool) preg_match('/(^| )'.preg_quote($wanted, '/').'( |$)/u', $name[1])), 0));

        return count($found) === 1 ? array_values($found)[0] : null;
    }

    /** @return list<string> the other names people give a country */
    public static function alsoCalled(string $alpha3): array
    {
        return array_map(strval(...), array_keys(self::ALSO, $alpha3, true));
    }

    public static function exists(?string $alpha3): bool
    {
        return $alpha3 !== null && isset(self::alpha2ByAlpha3()[$alpha3]);
    }

    public static function alpha2(string $alpha3): ?string
    {
        return self::alpha2ByAlpha3()[$alpha3] ?? null;
    }

    public static function fromAlpha2(?string $alpha2): ?string
    {
        return array_search($alpha2, self::alpha2ByAlpha3(), true) ?: null;
    }

    /** The ISO 3166-1 numeric code ("368" for IRQ), as world maps key their countries. */
    public static function numeric(string $alpha3): ?string
    {
        return self::numericByAlpha3()[$alpha3] ?? null;
    }

    /** @return array<string, string> alpha-3 => numeric. once() keys on the caller's arguments: keep this one argument-free. */
    private static function numericByAlpha3(): array
    {
        return once(function (): array {
            $map = [];
            foreach (ResourceBundle::create('supplementalData', 'ICUDATA', false)?->get('codeMappings') ?? [] as $row) {
                $numeric = (string) $row->get(1);
                $alpha3 = (string) $row->get(2);
                if (preg_match('/^\d{3}$/', $numeric) && preg_match('/^[A-Z]{3}$/', $alpha3)) {
                    $map[$alpha3] = $numeric;
                }
            }

            return $map;
        });
    }

    /** @return array<string, string> alpha-3 => alpha-2, current countries only */
    private static function alpha2ByAlpha3(): array
    {
        return once(function (): array {
            $data = ResourceBundle::create('supplementalData', 'ICUDATA', false);
            $regular = [];
            foreach ($data?->get('idValidity')?->get('region')?->get('regular') ?? [] as $entry) {
                foreach (self::expand((string) $entry) as $code) {
                    $regular[$code] = true;
                }
            }

            $map = [];
            foreach ($data?->get('codeMappings') ?? [] as $row) {
                [$alpha2, , $alpha3] = [(string) $row->get(0), (string) $row->get(1), (string) $row->get(2)];
                if (isset($regular[$alpha2]) && preg_match('/^[A-Z]{3}$/', $alpha3)) {
                    $map[$alpha3] = $alpha2;
                }
            }

            return $map;
        });
    }

    /** @return list<string> "AD" or a range such as "AE~G" (AE, AF, AG) */
    private static function expand(string $entry): array
    {
        if (! str_contains($entry, '~')) {
            return [$entry];
        }

        [$start, $end] = explode('~', $entry);
        $codes = [];
        foreach (range(substr($start, -1), $end) as $last) {
            $codes[] = substr($start, 0, -1).$last;
        }

        return $codes;
    }
}
