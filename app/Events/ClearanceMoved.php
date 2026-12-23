<?php

namespace App\Events;

use App\Enums\ClearanceStatus;
use App\Models\CustomsClearance;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A truck's customs file has a new status. $from is null when it was just opened. */
final class ClearanceMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly CustomsClearance $clearance, public readonly ?ClearanceStatus $from, public readonly bool $byStaff) {}
}
