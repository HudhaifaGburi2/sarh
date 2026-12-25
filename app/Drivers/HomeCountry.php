<?php

namespace App\Drivers;

use App\Enums\TruckBody;
use App\Support\Digits;

/**
 * Where a driver and their truck are from, and what that changes in the file (ADR 0009). An Iraqi has a
 * 12-digit national ID, a governorate and a plate with a letter and a governorate's code. A Syrian has
 * none of these, and brings a flatbed: Syrian tank trucks do not load here.
 */
final class HomeCountry
{
    public const IRAQ = 'IRQ';

    public const SYRIA = 'SYR';

    public const ALL = [self::IRAQ, self::SYRIA];

    /** The same, as phone numbers name them. */
    public const ALPHA2 = ['IQ', 'SY'];

    /** Rows of the paper form held to an Iraqi format by the reader (reader/sarh_reader/papers.py). */
    public const IRAQI_ROWS = ['national_id', 'governorate', 'plate_number', 'plate_letter', 'plate_region_code'];

    /** @return array<string, list<string>> */
    public static function idRule(string $country): array
    {
        return ['national_id' => $country === self::IRAQ ? ['regex:/^\d{12}$/'] : ['alpha_num:ascii', 'between:5,20']];
    }

    /** @return array<string, list<string>> */
    public static function plateRules(string $country): array
    {
        return $country === self::IRAQ ? [
            'plate_number' => ['required', 'regex:/^\d{1,7}$/'],
            'plate_letter' => ['required', 'regex:/^\p{L}{1,3}$/u'],
            'plate_region_code' => ['required', 'regex:/^(1[1-9]|2\d)$/'],
        ] : [
            'plate_number' => ['required', 'regex:/^\d{3,9}$/'],
            'plate_letter' => ['nullable', 'regex:/^\p{L}{1,3}$/u'],
            'plate_region_code' => ['nullable', 'digits_between:1,4'],
        ];
    }

    /**
     * What a Syrian file says in one place and an Iraqi one in three: a plate such as "123456_81" or "ABC 123456" is the
     * long number and what stands beside it. An address in Syria is not one of our governorates.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function tidy(array $input, string $country): array
    {
        if ($country === self::IRAQ) {
            return $input;
        }

        unset($input['governorate']);
        $written = is_scalar($input['plate_number'] ?? null) ? trim(Digits::latin((string) $input['plate_number'])) : '';

        if (! preg_match('/^(\p{L}{0,3})[\s_\-\/]*(\d{3,9})(?:[\s_\-\/]+(\d{1,4}))?$/u', $written, $parts)) {
            return $input;
        }

        return [
            ...$input, 'plate_number' => $parts[2],
            ...$parts[1] === '' ? [] : ['plate_letter' => $parts[1]],
            ...($parts[3] ?? '') === '' ? [] : ['plate_region_code' => $parts[3]],
        ];
    }

    public static function body(string $country, ?TruckBody $chosen): TruckBody
    {
        return $country === self::IRAQ ? $chosen ?? TruckBody::Tank : TruckBody::Flatbed;
    }
}
