<?php

namespace App\Livewire\Account;

use App\Merchants\MerchantOrders;
use Illuminate\Contracts\View\View;

/** A merchant's orders, how much has arrived, and the trucks that bring the rest. */
class Orders extends CompanyPage
{
    public function render(): View
    {
        return view('livewire.account.orders', ['orders' => MerchantOrders::of($this->company)]);
    }
}
