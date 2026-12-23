<?php

namespace App\Events;

use App\Models\LoyaltyRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A driver chose a reward for their points. */
final class RewardChosen implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly LoyaltyRequest $request) {}
}
