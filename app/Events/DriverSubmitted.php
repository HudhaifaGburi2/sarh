<?php

namespace App\Events;

use App\Models\Driver;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A driver sent their file for approval. */
class DriverSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Driver $driver) {}
}
