<?php

namespace App\Livewire\Account;

use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Merchants\MerchantOrders;
use App\Models\Organization;
use App\Models\Shipment;
use App\Shipments\ConfirmDelivery;
use App\Shipments\ExpectedArrival;
use App\Shipments\TripTimeline;
use App\Support\Weight;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/** One truck on its way to a merchant: where it is in its trip, what it carries, and what arrived. */
class Truck extends CompanyPage
{
    #[Locked]
    public string $tracking = '';

    /** Tons, as read from the customer's scale. */
    public string $received = '';

    public bool $notWeighed = false;

    /** "1" whole, "0" not. */
    public string $seals = '';

    public string $note = '';

    public function mount(Organization $company, string $tracking = ''): void
    {
        parent::mount($company);
        $this->tracking = $tracking;
    }

    public function confirm(ConfirmDelivery $confirm): void
    {
        $this->validate([
            'received' => [Rule::requiredIf(! $this->notWeighed), 'max:20', function (string $attribute, string $value, \Closure $fail): void {
                $kg = Weight::kg($value);

                // Someone who types kilograms means the same.
                if (! $this->notWeighed && ($kg === null || $kg < 1000 || $kg > 100000)) {
                    $fail(__('partners.truck.weight_wrong'));
                }
            }],
            'seals' => ['required', 'in:0,1'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['required' => __('partners.truck.required'), 'in' => __('partners.truck.required')]);

        $this->attempt(
            fn () => $confirm($this->trip(), $this->by(), $this->notWeighed ? null : Weight::kg($this->received), $this->seals === '1', trim($this->note) ?: null),
            __('partners.truck.confirmed'),
        );
    }

    public function render(): View
    {
        $trip = $this->trip();

        return view('livewire.account.truck', [
            'trip' => $trip,
            'steps' => TripTimeline::of($trip),
            'expected' => ExpectedArrival::of($trip),
            'certificate' => $trip->certificate?->isConfirmed() ? $trip->certificate : null,
            'hasReceipt' => $trip->paper(ShipmentPaperKind::Receipt)?->photo() !== null,
            'canConfirm' => in_array($trip->status, [ShipmentStatus::Arrived, ShipmentStatus::Delivered], true) && $trip->delivery_confirmed_at === null,
        ]);
    }

    private function trip(): Shipment
    {
        return MerchantOrders::truck($this->company, $this->tracking) ?? abort(404);
    }
}
