<?php

namespace App\Livewire\Account;

use App\Certificates\Yard;
use App\Drivers\DriverSheet;
use App\Enums\OrganizationType;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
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
        $group = $this->groups()->get($order);

        // They loaded, or their trip was cancelled, while the page stood open.
        if ($group === null || $group['trips']->isEmpty()) {
            $this->say(__('partners.groups.gone'), 'info');

            return null;
        }

        $drivers = Driver::query()->whereKey($group['trips']->pluck('driver_id'))->orderBy('full_name')->orderBy('id')->get();

        return DriverSheet::download($drivers, DriverSheet::FORM, self::buyer($group['order'], 'ar'), $this->user());
    }

    public function render(): View
    {
        return view('livewire.account.groups', ['sites' => Yard::sites($this->company), 'groups' => $this->groups()]);
    }

    /** The company the trucks load for; ourselves when it is our own stock. */
    public static function buyer(?Order $order, ?string $locale = null): string
    {
        return $order->merchant->name ?? (string) config('sarh.legal_name.'.($locale ?? app()->getLocale()));
    }

    /** @return Collection<int, array{order: Order|null, trips: Collection<int, Shipment>}> by order; those with drivers first */
    private function groups(): Collection
    {
        $trips = Yard::coming($this->company)->toBase()->groupBy(fn (Shipment $trip): int => (int) $trip->order_id);
        $withDrivers = $trips->map(fn (Collection $group): array => ['order' => $group->first()?->order, 'trips' => $group]);

        return $withDrivers->union(Yard::orders($this->company)->toBase()->keyBy('id')->map(fn (Order $order): array => ['order' => $order, 'trips' => new Collection]));
    }
}
