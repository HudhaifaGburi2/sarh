<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Human references such as QR-20261220-0042: a prefix, the date in Baghdad and a number
 * that restarts each day. The counter row is locked while it is read and raised, so two
 * requests in the same second never get the same number, and numbers are never reused.
 */
final class References
{
    public static function next(string $prefix, ?CarbonInterface $at = null): string
    {
        $at ??= now();

        return self::format($prefix, $at, self::raise($prefix.'-'.self::day($at)));
    }

    /** The next number of this counter, always above $used. */
    private static function raise(string $key, int $used = 0): int
    {
        // One statement, so two people never hold the row and wait for each other. LAST_INSERT_ID keeps the number for this connection.
        return DB::transaction(function () use ($key, $used): int {
            DB::insert('insert into reference_counters (`key`, `value`, created_at, updated_at) values (?, last_insert_id(?), ?, ?) on duplicate key update `value` = last_insert_id(greatest(`value`, ?) + 1), updated_at = values(updated_at)', [$key, $used + 1, now(), now(), $used]);

            return (int) DB::scalar('select last_insert_id()');
        });
    }

    /**
     * SO-20261219-THA-000003-O: the company's own number of an offer (ADR 0027). The serial counts for each country and never restarts.
     *
     * @param  int  $used  the last serial given outside this system, on paper or in the register
     */
    public static function offer(string $country, int $used = 0, ?CarbonInterface $at = null): string
    {
        return sprintf('SO-%s-%s-%06d-O', self::day($at ?? now()), $country, self::raise("SO-{$country}", $used));
    }

    /** QR-20261220-0042 for the 42nd reference of that day (in Baghdad). */
    public static function format(string $prefix, CarbonInterface $at, int $number): string
    {
        return sprintf('%s-%s-%04d', $prefix, self::day($at), $number);
    }

    /** The day in Baghdad, as it stands in a number. */
    public static function day(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone((string) config('sarh.display_timezone'))->format('Ymd');
    }
}
