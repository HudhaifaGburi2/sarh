<?php

namespace App\Loyalty;

use App\Enums\DriverStatus;
use App\Models\Driver;
use Illuminate\Support\Str;

/** A driver brings another one: a link with their code, which the new driver's app keeps until they sign in. */
final class Invitations
{
    /** Letters and digits nobody mixes up. */
    private const SIGNS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function link(Driver $driver): string
    {
        return url('/driver').'?from='.self::code($driver);
    }

    public static function code(Driver $driver): string
    {
        while ($driver->invite_code === null) {
            $code = implode('', array_map(fn (): string => self::SIGNS[random_int(0, strlen(self::SIGNS) - 1)], range(1, 7)));

            if (Driver::query()->where('invite_code', $code)->doesntExist()) {
                Driver::query()->whereKey($driver->id)->whereNull('invite_code')->update(['invite_code' => $code]);
                $driver->invite_code = Driver::query()->whereKey($driver->id)->value('invite_code');
            }
        }

        return $driver->invite_code;
    }

    /** Counts only for someone who has only just begun, and never for oneself. */
    public static function accept(Driver $driver, ?string $code): void
    {
        $code = Str::upper(trim((string) $code));

        if ($code === '' || $driver->invited_by_id !== null || $driver->status !== DriverStatus::Draft) {
            return;
        }

        $inviter = Driver::query()->where('invite_code', $code)->whereKeyNot($driver->id)->value('id');

        if ($inviter !== null) {
            $driver->forceFill(['invited_by_id' => $inviter])->save();
        }
    }
}
