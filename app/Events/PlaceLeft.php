<?php

namespace App\Events;

use App\Models\LoadPlace;
use App\Support\Origin;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A driver no longer waits for, or holds, a place: they gave it up, did not answer, or we took
 * it back ($place->status says which). $hadTrip: it was a taken place, and its shipment is
 * cancelled.
 */
final class PlaceLeft implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public readonly bool $byStaff;

    public function __construct(public readonly LoadPlace $place, public readonly bool $hadTrip, Origin $by)
    {
        $this->byStaff = $by->isStaff();
    }
}
