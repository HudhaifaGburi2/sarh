<?php

namespace App\Events;

use App\Models\LoadPlace;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A driver holds a place and has a shipment. */
final class PlaceTaken implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly LoadPlace $place) {}
}
