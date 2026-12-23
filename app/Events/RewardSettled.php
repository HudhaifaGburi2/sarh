<?php

namespace App\Events;

use App\Models\LoyaltyRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Our staff approved, gave or refused a reward. */
final class RewardSettled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly LoyaltyRequest $request) {}
}
