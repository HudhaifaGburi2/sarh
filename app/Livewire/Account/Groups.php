<?php

namespace App\Livewire\Account;

use App\Certificates\Yard;
use App\Drivers\DriverSheet;
use App\Enums\OrganizationType;
use App\Models\Driver;
use App\Models\Shipment;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The drivers who will load at a manufacturer's sites, by order, with the company each order is for. The
 * manufacturer downloads each group as an Excel file and asks for the security permit with it (ADR 0029).
 */
class Groups extends CompanyPage
{
    protected const TYPE = OrganizationType::Manufacturer;

    /** @param int $order 0: our own stock */
    public function download(int $order): ?StreamedResponse
    {
        $trips = $this->groups()->get($order);

        // They loaded, or their trip was cancelled, while the page stood open.
        if ($trips === null) {
            $this->say(__('partners.groups.gone'), 'info');

            return null;
        }

        $drivers = Driver::query()->whereKey($trips->pluck('driver_id'))->orderBy('full_name')->orderBy('id')->get();

        return DriverSheet::download($drivers, DriverSheet::FORM, self::buyer($trips->firstOrFail(), 'ar'), $this->user());
    }

    public function render(): View
    {
        return view('livewire.account.groups', ['sites' => Yard::sites($this->company), 'groups' => $this->groups()]);
    }

    /** The company the truck loads for; ourselves when it is our own stock. */
    public static function buyer(Shipment $trip, ?string $locale = null): string
    {
        return $trip->order->merchant->name ?? (string) config('sarh.legal_name.'.($locale ?? app()->getLocale()));
    }

    /** @return \Illuminate\Support\Collection<int, Collection<int, Shipment>> by order */
    private function groups(): \Illuminate\Support\Collection
    {
        return Yard::coming($this->company)->groupBy(fn (Shipment $trip): int => (int) $trip->order_id)->toBase();
    }
}
