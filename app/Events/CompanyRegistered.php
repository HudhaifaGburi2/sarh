<?php

namespace App\Events;

use App\Models\Organization;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A company filled in its registration: staff look at it. */
class CompanyRegistered
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Organization $company) {}
}
