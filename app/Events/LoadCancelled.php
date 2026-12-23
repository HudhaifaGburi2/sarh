<?php

namespace App\Events;

use App\Models\Load;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** We called a load off. Each driver's place ends with its own PlaceLeft. */
final class LoadCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Load $load) {}
}
