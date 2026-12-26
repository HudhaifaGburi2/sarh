<?php

namespace App\Orders;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\QuoteStatus;
use App\Enums\Refusal;
use App\Enums\SiteType;
use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\Site;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/** The offer was agreed: the merchant's request becomes an order, ready for trucks. */
final class OrderFromQuote
{
    /** The company we know this customer as: theirs already, or the one with their phone. */
    public static function knownMerchant(QuoteRequest $quote): ?Organization
    {
        return $quote->organization ?? Organization::query()->where('type', OrganizationType::Merchant)->where('contact_phone_e164', $quote->phone_e164)->oldest('id')->first();
    }

    /**
     * Once for each request. Without a merchant or a destination in $data, both are made from what the customer wrote.
     *
     * @param  array{merchant_id?: int|string|null, product_id: int|string, quantity_kg: int, loading_site_id?: int|string|null, destination_site_id?: int|string|null, incoterm?: mixed, contract_reference?: string|null, notes?: string|null}  $data
     *
     * @throws Refused
     */
    public function __invoke(QuoteRequest $quote, array $data): Order
    {
        return DB::transaction(function () use ($quote, $data): Order {
            $quote = QuoteRequest::query()->lockForUpdate()->findOrFail($quote->id);

            // A colleague pressed in the same minute: one agreement, one order.
            if ($made = $quote->orders()->first()) {
                throw new Refused(Refusal::HasOrder, ['order' => $made->reference]);
            }

            $merchant = Organization::query()->find($data['merchant_id'] ?? null) ?? Organization::query()->create([
                'type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Approved, 'name' => $quote->company,
                'country_iso3' => $quote->country_iso3, 'contact_name' => $quote->customer_name, 'contact_phone_e164' => $quote->phone_e164,
            ]);
            $place = $quote->destination_port ?: $quote->city;
            // The place an earlier order made from the same words is this place.
            $site = ['type' => SiteType::Customer, 'organization_id' => $merchant->id, 'name' => mb_substr($place ? "{$merchant->name}، {$place}" : $merchant->name, 0, 160), 'country_iso3' => $quote->country_iso3];
            $destination = $data['destination_site_id'] ?? Site::query()->firstOrCreate($site, [
                'city' => $place ? mb_substr($place, 0, 80) : null,
                'contact_name' => $quote->customer_name, 'contact_phone_e164' => $quote->phone_e164,
            ])->id;

            $quote->organization_id ??= $merchant->id;
            $quote->status = QuoteStatus::Won;
            $quote->save();

            $order = Order::query()->create([...$data, 'contract_reference' => ContractNumber::clean($data['contract_reference'] ?? null), 'merchant_id' => $merchant->id, 'destination_site_id' => $destination, 'quote_request_id' => $quote->id]);
            ContractFactory::share($order);

            return $order;
        });
    }
}
