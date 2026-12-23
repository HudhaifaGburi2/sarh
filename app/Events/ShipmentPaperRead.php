<?php

namespace App\Events;

use App\Models\ShipmentPaper;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** The photo of a paper was read, or could not be: its status and reason say which. */
final class ShipmentPaperRead implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly ShipmentPaper $paper) {}
}
