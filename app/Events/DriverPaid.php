<?php

namespace App\Events;

use App\Models\DriverPayment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Money was handed over for a trip. For a company's truck it went to the company. */
final class DriverPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly DriverPayment $payment) {}
}
