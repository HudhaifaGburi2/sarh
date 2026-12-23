<?php

namespace App\Loyalty;

use Illuminate\Support\Carbon;

/** Where a driver stands: their level, by the trips closed in the last 12 months, and the one after it. */
final readonly class Standing
{
    /** @param Carbon|null $heldUntil after too many late cancellations: until then they do not go ahead of others */
    public function __construct(public Level $level, public int $trips, public ?Level $next, public ?Carbon $heldUntil = null) {}

    /** How many minutes before others a new load opens to them. */
    public function earlyMinutes(): int
    {
        return $this->heldUntil ? 0 : $this->level->earlyMinutes;
    }

    /** How many trips to the next level. */
    public function tripsLeft(): int
    {
        return $this->next ? max(0, $this->next->trips - $this->trips) : 0;
    }
}
