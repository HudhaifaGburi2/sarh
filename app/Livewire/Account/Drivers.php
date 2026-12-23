<?php

namespace App\Livewire\Account;

use App\Enums\OrganizationType;
use App\Loads\CompanyBoard;
use App\Support\WhatsApp;
use Illuminate\Contracts\View\View;

/** The people who drive for a cargo company: free or on a trip, and whose papers run out. No ID numbers. */
class Drivers extends CompanyPage
{
    protected const TYPE = OrganizationType::Carrier;

    public function render(): View
    {
        return view('livewire.account.drivers', [
            'drivers' => CompanyBoard::drivers($this->company),
            // Drivers register themselves and name their company; we approve them.
            'invite' => 'https://wa.me/?text='.rawurlencode(__('partners.drivers.message', ['company' => $this->company->name, 'url' => url('/driver')], 'ar')),
            'help' => WhatsApp::link(__('partners.drivers.help_message', ['company' => $this->company->name], 'ar')),
        ]);
    }
}
