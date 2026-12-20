<?php

namespace App\Support;

/** The site's locales from config/laravellocalization.php, Arabic first. */
final class Locales
{
    /** @return array<string, array{name: string, native: string, dir: string}> */
    public static function all(): array
    {
        $locales = [];

        foreach ((array) config('laravellocalization.supportedLocales') as $code => $locale) {
            $locale = (array) $locale;
            $locales[(string) $code] = [
                'name' => (string) ($locale['name'] ?? $code),
                'native' => (string) ($locale['native'] ?? $code),
                'dir' => (string) ($locale['dir'] ?? 'ltr'),
            ];
        }

        return $locales;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function supports(string $locale): bool
    {
        return array_key_exists($locale, self::all());
    }
}
