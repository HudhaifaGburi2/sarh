<?php

namespace App\Support;

use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/** Phone numbers stored in E.164 (+9647…) and shown as +964 7XX XXX XXXX. */
final class Phone
{
    public static function international(string $e164): string
    {
        try {
            return (new PhoneNumber($e164))->formatInternational();
        } catch (Throwable) {
            return $e164;
        }
    }

    /**
     * A typed number in E.164, or null when it is not a real one. Arabic digits, spaces and a
     * leading 00 are accepted; without a country code it is read as a number of $region.
     */
    public static function e164(?string $value, string $region = 'IQ'): ?string
    {
        $value = preg_replace('/^00/', '+', (string) preg_replace('/[^\d+]/', '', Digits::latin((string) $value)));

        if ($value === null || $value === '') {
            return null;
        }

        try {
            $number = new PhoneNumber($value, $region);

            return $number->isValid() ? $number->formatE164() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** The country of a number as ISO 3166 alpha-2 ("IQ"), or null when it cannot be told. */
    public static function country(string $e164): ?string
    {
        try {
            return (new PhoneNumber($e164))->getCountry();
        } catch (Throwable) {
            return null;
        }
    }

    /** What to look for with LIKE in saved numbers: 0770… and ٠٧٧٠… find +964770…. Words are left as they are. */
    public static function pattern(string $typed): string
    {
        $latin = Digits::latin($typed);

        return '%'.(preg_match('/^[\d\s+()-]+$/', $latin) ? ltrim((string) preg_replace('/\D/', '', $latin), '0') : $typed).'%';
    }

    /** "+964 ••• ••• 4567": enough to recognise a number, not to read it. */
    public static function masked(string $e164): string
    {
        return substr($e164, 0, 4).' ••• ••• '.substr($e164, -4);
    }
}
