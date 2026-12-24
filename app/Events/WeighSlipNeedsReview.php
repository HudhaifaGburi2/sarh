<?php

namespace App\Events;

use App\Models\WeighSlip;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A photo of the weighbridge slip arrived: a person confirms its weight. */
final class WeighSlipNeedsReview implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly WeighSlip $slip) {}
}
