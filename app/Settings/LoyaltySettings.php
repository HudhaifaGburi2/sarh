<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** The drivers' loyalty program, edited in the admin. Changes count from now on: points already given stay. */
class LoyaltySettings extends Settings
{
    /** Drivers see the program. Points are counted before that too, so early drivers lose nothing. */
    public bool $is_open;

    public string $name_ar;

    public string $name_en;

    /** What a point costs us, for the reports. A decimal string, in USD. */
    public string $point_usd;

    /** New loads open to the higher levels first, unless staff say otherwise on the load. */
    public bool $early_access;

    /** This many late cancellations in this many days, and new loads open to the driver with everybody else. 0 never. */
    public int $late_limit;

    public int $late_days;

    /** @var array<string, int> by App\Enums\PointReason */
    public array $points;

    /** @phpstan-var list<array{name_ar: string, name_en: string, trips: int, early_minutes: int, gain_ar: string|null, gain_en: string|null}> */
    public array $levels;

    /** @phpstan-var list<array{name: string, from: string, to: string}> days on which a trip earns more */
    public array $holidays;

    public static function group(): string
    {
        return 'loyalty';
    }
}
