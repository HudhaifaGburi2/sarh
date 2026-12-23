<?php

namespace App\Livewire\Account;

use App\Customs\BrokerDesk;
use App\Enums\OrganizationType;
use Illuminate\Contracts\View\View;

/** The trucks a customs broker clears for us: what waits first, then what was cleared. */
class Clearances extends CompanyPage
{
    protected const TYPE = OrganizationType::Broker;

    public function render(): View
    {
        return view('livewire.account.clearances', ['open' => BrokerDesk::open($this->company), 'done' => BrokerDesk::done($this->company)]);
    }
}
