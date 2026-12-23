<?php

namespace App\Events;

use App\Models\DriverReading;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A photo of a paper was read, or could not be. Someone may be waiting for it outside the app. */
class DriverPaperRead implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public DriverReading $reading) {}
}
