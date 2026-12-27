<?php

namespace App\Support;

use libphonenumber\CountryCodeToRegionCodeMap;

/** The countries a phone number can belong to, for the phone field (x-phone-input): name, code, flag and what finds them. */
final class DialCodes
{
    /** Shown first: us, our neighbours and the largest buyers. */
    public const FIRST = ['IRQ', 'JOR', 'SYR', 'TUR', 'ARE', 'SAU', 'KWT', 'IND', 'CHN'];

    /** @return array<string, string> alpha-3 => "+962", in the order of Countries::all() */
    public static function all(): array
    {
        $regions = [];
        foreach (CountryCodeToRegionCodeMap::COUNTRY_CODE_TO_REGION_CODE_MAP as $code => $of) {
            foreach ($of as $region) {
                $regions[$region] = "+{$code}";
            }
        }

        $codes = [];
        foreach (array_keys(Countries::all()) as $alpha3) {
            if ($code = $regions[Countries::alpha2($alpha3)] ?? null) {
                $codes[$alpha3] = $code;
            }
        }

        return $codes;
    }

    /** @return array{0: string, 1: string} "+964770…" as its country and the rest, as the phone field keeps them; without a country the whole number */
    public static function split(string $e164): array
    {
        $country = (string) Countries::fromAlpha2(Phone::country($e164));
        $code = self::all()[$country] ?? null;

        return $code !== null && str_starts_with($e164, $code) ? [$country, substr($e164, strlen($code))] : ['', $e164];
    }

    /**
     * For resources/js/phone.js: code, flag, name, dial code, whether it is the main country of that code, and
     * its names in both languages as plain letters to search in.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: string}>
     */
    public static function options(): array
    {
        $names = Countries::all();
        $arabic = Countries::all('ar');
        $english = Countries::all('en');
        $options = [];

        foreach (self::all() as $alpha3 => $code) {
            $alpha2 = (string) Countries::alpha2($alpha3);
            $main = CountryCodeToRegionCodeMap::COUNTRY_CODE_TO_REGION_CODE_MAP[(int) substr($code, 1)][0] === $alpha2;
            $words = [$arabic[$alpha3], $english[$alpha3], ...Countries::alsoCalled($alpha3), $alpha2, $alpha3];
            $options[] = [$alpha3, strtolower($alpha2), $names[$alpha3], $code, (int) $main, implode(' ', array_map(PersonName::plain(...), $words))];
        }

        return $options;
    }

    public static function flag(string $alpha3): string
    {
        return asset('images/flags/'.strtolower((string) Countries::alpha2($alpha3)).'.webp');
    }
}
