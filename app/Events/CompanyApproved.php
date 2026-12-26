<?php

namespace App\Events;

use App\Models\Organization;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Staff approved a company that registered itself. */
class CompanyApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Organization $company) {}
}
