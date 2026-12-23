<?php

namespace App\Livewire\Account;

use App\Merchants\MerchantAccount;
use Illuminate\Contracts\View\View;

/** The quotation requests a merchant sent. */
class Requests extends CompanyPage
{
    public function render(): View
    {
        return view('livewire.account.requests', ['requests' => MerchantAccount::requests($this->company)]);
    }
}
