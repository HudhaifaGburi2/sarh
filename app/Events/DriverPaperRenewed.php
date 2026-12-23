<?php

namespace App\Events;

use App\Enums\DriverDocument;
use App\Models\Driver;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A driver sent a new photo of a paper that ran out or soon does. Its new date is still to be written. */
class DriverPaperRenewed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Driver $driver, public readonly DriverDocument $document) {}
}
