<?php

namespace App\Livewire\Account;

use App\Certificates\Yard;
use App\Enums\OrganizationType;
use Illuminate\Contracts\View\View;

/** The certificates a manufacturer gave our trucks, and the Excel files it sent. */
class Certificates extends CompanyPage
{
    protected const TYPE = OrganizationType::Manufacturer;

    public function render(): View
    {
        return view('livewire.account.certificates', [
            'certificates' => Yard::certificates($this->company),
            'sheets' => Yard::sheets($this->company),
        ]);
    }
}
