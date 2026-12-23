<?php

namespace App\Events;

use App\Models\LoadPlace;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A place came free and is kept for this driver until offer_expires_at. */
final class PlaceOffered implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly LoadPlace $place) {}
}
