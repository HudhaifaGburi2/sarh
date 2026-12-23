<?php

namespace App\Drivers\Reading;

use App\Models\Driver;
use Illuminate\Support\Facades\RateLimiter;

/** Every reading costs money: so many a day for each driver, and for everyone together. */
final class ReadingBudget
{
    public function __construct(private readonly PaperReader $reader) {}

    /** Counts one reading for the driver. When it may not go ahead, the reason in a word for us. */
    public function take(Driver $driver): ?string
    {
        $key = 'reading:driver:'.$driver->id;

        if (! $this->reader->isReady()) {
            return 'not set up';
        }
        // Not tooManyAttempts(): it lets the first one through even when the ceiling is 0.
        if (RateLimiter::attempts($key) >= (int) config('sarh.reading.per_day_driver')
            || RateLimiter::attempts('reading:total') >= (int) config('sarh.reading.per_day_total')) {
            return 'limit reached';
        }

        RateLimiter::hit($key, 86400);
        RateLimiter::hit('reading:total', 86400);

        return null;
    }
}
