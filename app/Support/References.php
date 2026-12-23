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
        $key = $prefix.'-'.self::day($at);

        // One statement, so two people never hold the row and wait for each other. LAST_INSERT_ID keeps the number for this connection.
        $value = DB::transaction(function () use ($key): int {
            DB::insert('insert into reference_counters (`key`, `value`, created_at, updated_at) values (?, last_insert_id(1), ?, ?) on duplicate key update `value` = last_insert_id(`value` + 1), updated_at = values(updated_at)', [$key, now(), now()]);

            return (int) DB::scalar('select last_insert_id()');
        });

        return self::format($prefix, $at, $value);
    }

    /** QR-20261220-0042 for the 42nd reference of that day (in Baghdad). */
    public static function format(string $prefix, CarbonInterface $at, int $number): string
    {
        return sprintf('%s-%s-%04d', $prefix, self::day($at), $number);
    }

    private static function day(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone((string) config('sarh.display_timezone'))->format('Ymd');
    }
}
