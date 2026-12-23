<?php

namespace App\Events;

use App\Models\Load;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A load is on the drivers' screen for the first time. */
final class LoadOpened implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Load $load) {}
}
