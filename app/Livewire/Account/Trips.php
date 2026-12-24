<?php

namespace App\Livewire\Account;

use App\Enums\OrganizationType;
use App\Enums\ShipmentStatus;
use App\Loads\CompanyBoard;
use Illuminate\Contracts\View\View;
use Livewire\WithPagination;

/** A cargo company's trips and what we owe it for them. What it gives its driver is between them. */
class Trips extends CompanyPage
{
    use WithPagination;

    protected const TYPE = OrganizationType::Carrier;

    private const PER_PAGE = 20;

    public function render(): View
    {
        $trips = CompanyBoard::trips($this->company);
        $relations = ['driver', 'product', 'loadingSite', 'destination', 'certificate', 'weighSlip', 'payments'];

        return view('livewire.account.trips', [
            'live' => (clone $trips)->live()->with($relations)->orderBy('id')->get(),
            'past' => (clone $trips)->whereIn('status', [ShipmentStatus::Delivered, ShipmentStatus::Closed])->with($relations)->orderByDesc('delivered_at')->orderByDesc('id')->paginate(self::PER_PAGE)
                // Livewire gives the path without its first slash, and the links would lead nowhere.
                ->withPath(route('account.page', [$this->company, 'trips'])),
            // Decimals stay decimals: the database adds them.
            'due' => (clone $trips)->payDue()->selectRaw('driver_fee_currency, SUM(driver_fee - driver_paid) AS due, COUNT(*) AS trips')->groupBy('driver_fee_currency')
                ->toBase()->get()->map(fn (object $row): array => ['currency' => (string) $row->driver_fee_currency, 'amount' => (string) $row->due, 'trips' => (int) $row->trips])->all(),
        ]);
    }
}
