<?php

namespace App\Events;

use App\Models\Driver;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Staff approved a driver, sent the file back or suspended them: see the driver's status. */
class DriverReviewed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Driver $driver) {}
}
