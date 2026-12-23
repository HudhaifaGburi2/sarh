<?php

namespace App\Filament\Support;

use App\Support\Refused;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/** Runs a business action from a button. When a rule says no, the reason is shown and the form stays open. */
final class Attempt
{
    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    public static function run(Closure $do, ?string $done = null): mixed
    {
        $result = self::quietly($do);
        Notification::make()->title($done ?? __('loads.actions.done'))->success()->send();

        return $result;
    }

    /**
     * For a button that says itself how it went.
     *
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    public static function quietly(Closure $do): mixed
    {
        try {
            return $do();
        } catch (Refused $refused) {
            Notification::make()->title($refused->forStaff())->danger()->send();

            throw new Halt;
        }
    }
}
