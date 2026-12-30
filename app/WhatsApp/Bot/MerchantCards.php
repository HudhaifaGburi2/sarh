<?php

namespace App\WhatsApp\Bot;

use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Http\Controllers\AccountController;
use App\Loads\GroupMessage;
use App\Merchants\MerchantAccount;
use App\Merchants\MerchantOrders;
use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Shipments\ExpectedArrival;
use App\Support\Weight;
use App\WhatsApp\Reply;
use Illuminate\Database\Eloquent\Collection;

/** What a merchant reads in the chat. As on the website: never the driver, our supplier or a price (ADR 0016), except the price we offered them (ADR 0035). */
final class MerchantCards
{
    /** Leaves room in the list for the three rows under the trucks. */
    private const TRUCKS = 7;

    private const ORDERS = 5;

    /**
     * @param  Collection<int, Organization>  $companies
     * @param  string|null  $driver  as in requests()
     */
    public static function orders(Collection $companies, ?string $driver = null): Reply
    {
        $orders = $companies->flatMap(fn (Organization $company): Collection => MerchantOrders::of($company))
            // Called off before a truck went: nothing of it will come.
            ->reject(fn (Order $order): bool => $order->status === OrderStatus::Cancelled && $order->shipments->isEmpty());

        if ($orders->isEmpty()) {
            return self::requests($companies, $driver, hasOrders: false);
        }

        $text = $orders->take(self::ORDERS)->map(function (Order $order): string {
            $done = MerchantOrders::progress($order);

            return __('bot.buyer.order', [
                'number' => $order->reference, 'product' => $order->product->localized('name')->text, 'total' => Weight::label($order->quantity_kg),
                'delivered' => Weight::label($done['delivered']), 'moving' => Weight::label($done['moving']),
            ]);
        })->implode("\n\n");

        // On the road first, then those that arrived last.
        $all = $orders->flatMap(fn (Order $order): Collection => $order->shipments);
        $trucks = $all->sortBy(fn (Shipment $trip): array => [$trip->isDelivered() ? 1 : 0, -$trip->id])->take(self::TRUCKS)
            ->mapWithKeys(fn (Shipment $trip): array => ["buy.truck:{$trip->tracking_no}" => [$trip->tracking_no, implode(' · ', array_filter([$trip->status->label(), self::expected($trip), $trip->plate]))]]);

        // What has no room here is not left out in silence.
        if (($all->count() > self::TRUCKS || $orders->count() > self::ORDERS) && AccountController::isOpen()) {
            $text .= "\n\n".__('bot.buyer.rest')."\n".url('/'.app()->getLocale().'/account');
        }

        return Reply::text($text."\n\n".__($trucks->isEmpty() ? 'bot.buyer.no_trucks' : 'bot.buyer.which'))->list(__('bot.buttons.pick_truck'), [
            ...$trucks,
            'buy.requests' => __('bot.buttons.requests'),
            'buy.quote' => __('bot.buttons.quote'),
            'human' => __('bot.buttons.sales'),
        ]);
    }

    /**
     * @param  Collection<int, Organization>  $companies
     * @param  string|null  $driver  the button (bot.buttons) for someone who drives, or may want to
     */
    public static function requests(Collection $companies, ?string $driver, bool $hasOrders): Reply
    {
        $requests = $companies->flatMap(fn (Organization $company): Collection => MerchantAccount::requests($company))->take(self::ORDERS);
        $ways = [
            ...$hasOrders ? ['buy.orders' => __('bot.buttons.orders')] : [],
            'buy.quote' => __('bot.buttons.quote'), 'human' => __('bot.buttons.sales'),
            ...$driver ? ['buy.driver' => __("bot.buttons.{$driver}")] : ($hasOrders ? [] : Language::button()),
        ];

        if ($requests->isEmpty()) {
            return Reply::text(__('bot.buyer.nothing'))->choices($ways);
        }

        $about = fn (QuoteRequest $request): string => implode(' · ', [$request->productName() ?: __('account.general_request'), __("account.status.{$request->status->value}")]);

        // The number of a request is as long as a row may be: 24.
        return Reply::text(__('bot.buyer.requests')."\n".$requests->map(fn (QuoteRequest $request): string => "{$request->reference} · {$about($request)}")->implode("\n")."\n\n".__('bot.buyer.which_request'))
            ->list(__('bot.buttons.choose'), [...$requests->mapWithKeys(fn (QuoteRequest $request): array => ["buy.request:{$request->reference}" => [$request->reference, $about($request)]]), ...$ways]);
    }

    /** One request by its number: where it stands, or the price as we sent it (ADR 0035). */
    public static function request(QuoteRequest $quote): Reply
    {
        $offer = $quote->latestOffer;
        $isOpen = $quote->status->isOpen();
        $status = __('bot.trip.status', ['status' => __("account.status.{$quote->status->value}")]);

        $text = $offer
            ? implode("\n\n", [$offer->body, ...match (true) {
                ! $isOpen => [$status],
                $offer->isExpired() => [__('bot.buyer.expired')],
                default => [],
            }])
            : implode("\n\n", [
                // A word first: the first letter decides the direction of the whole message.
                '*'.__('bot.buttons.follow')."*\n{$quote->reference}\n{$status}", Quote::about($quote),
                // Without a price here, "offer sent" means that a person sent it.
                ...in_array($quote->status, [QuoteStatus::New, QuoteStatus::Contacted], true) ? [__('bot.buyer.preparing')] : [],
            ]);

        // Under buttons WhatsApp takes 1024 characters, under a list 4096.
        $ways = ['human' => __('bot.buttons.sales'), 'buy.requests' => __('bot.buttons.requests'), ...Navigation::home()];

        return mb_strlen($text) > Reply::TEXT ? Reply::text($text)->list(__('bot.buttons.choose'), $ways) : Reply::text($text)->buttons($ways);
    }

    public static function truck(Organization $company, Shipment $trip): Reply
    {
        $locale = app()->getLocale();
        $language = Language::spoken();
        $certificate = $trip->certificate?->isConfirmed() ? $trip->certificate : null;
        $isToConfirm = in_array($trip->status, [ShipmentStatus::Arrived, ShipmentStatus::Delivered], true) && ! $trip->delivery_confirmed_at;
        $weight = $trip->received_kg ?? $trip->loadedKg() ?? $trip->planned_kg;

        $lines = [
            // A word first: the first letter decides the direction of the whole message.
            '*'.__('partners.truck.number')." {$trip->tracking_no}*",
            $trip->product->localized('name')->text.' · '.Weight::label($weight),
            __('bot.loads.route', ['from' => GroupMessage::place($trip->loadingSite, $language), 'to' => GroupMessage::place($trip->destination, $language)]),
            $trip->plate ? __('bot.buyer.plate', ['plate' => "\u{2066}{$trip->plate}\u{2069}"]) : null,
            '',
            __('bot.trip.status', ['status' => $trip->status->label()]),
            self::expected($trip) ?? ($trip->status->isLive() && $trip->status !== ShipmentStatus::Arrived ? __('partners.truck.no_day') : null),
            $certificate ? __('partners.truck.certificate', ['number' => $certificate->certificate_no, 'day' => $certificate->issued_on?->format('d/m/Y')]) : null,
            $certificate && $certificate->seals !== [] ? __('partners.truck.seals', ['seals' => implode(', ', $certificate->seals)]) : null,
            ...AccountController::isOpen() ? ['', __($isToConfirm ? 'bot.buyer.confirm' : 'bot.buyer.more'), url("/{$locale}/account/{$company->code}/trucks/{$trip->tracking_no}")] : [],
        ];

        return Reply::text(implode("\n", array_filter($lines, fn (?string $line): bool => $line !== null)))->buttons([
            ...$trip->paper(ShipmentPaperKind::Receipt)?->photo() ? ["buy.receipt:{$trip->tracking_no}" => __('bot.buttons.receipt_photo')] : [],
            'buy.orders' => __('bot.buttons.orders'),
            'human' => __('bot.buttons.sales'),
        ]);
    }

    private static function expected(Shipment $trip): ?string
    {
        $day = ExpectedArrival::of($trip)?->day;

        $language = Language::spoken();

        return $day ? __('partners.orders.expected', ['day' => $day->locale($language === 'ar' ? 'ar_IQ' : $language)->isoFormat($language === 'zh' ? 'M月D日' : 'D MMMM')]) : null;
    }
}
