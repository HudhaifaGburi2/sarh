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

        $value = DB::transaction(function () use ($key): int {
            DB::table('reference_counters')->insertOrIgnore(['key' => $key, 'value' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $current = (int) DB::table('reference_counters')->where('key', $key)->lockForUpdate()->value('value');
            DB::table('reference_counters')->where('key', $key)->update(['value' => $current + 1, 'updated_at' => now()]);

            return $current + 1;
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
