<?php

namespace App\WhatsApp\Bot;

use App\Enums\DriverStatus;
use App\Enums\ShipmentPaperKind;
use App\Merchants\MerchantAccount;
use App\Merchants\MerchantOrders;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Support\Digits;
use App\WhatsApp\Incoming;
use App\WhatsApp\ReceiptLink;
use App\WhatsApp\Reply;

/**
 * "Where is my shipment?" for the people of a merchant: their orders and trucks, the photo of the
 * receipt, their requests and a new quotation. It only shows: what arrived is confirmed on the website.
 */
final class Merchant implements Flow
{
    public function __construct(private readonly Quote $quote) {}

    public function prefix(): string
    {
        return 'buy';
    }

    public function current(Chat $chat): ?Reply
    {
        if ($chat->isMerchant()) {
            return MerchantCards::orders($chat->merchants(), self::driverButton($chat));
        }

        $driver = $chat->driver();

        // A cargo company, a manufacturer or a broker: their work is on the website.
        if (! $driver && $chat->get('as') !== 'driver' && $chat->companies()->isNotEmpty()) {
            return Reply::text(__('bot.buyer.partner', ['company' => $chat->companies()->pluck('name')->first()]))->link(__('bot.buttons.account'), url('/'.app()->getLocale().'/account'));
        }

        // Both: ask once, and only when nothing of theirs as a driver waits.
        return $driver?->status === DriverStatus::Approved && $chat->get('as') === null && ! $driver->liveTrip() && $chat->merchants()->isNotEmpty()
            ? Reply::text(__('bot.buyer.both'))->buttons(['buy.driver' => __('bot.buttons.driver'), 'buy.orders' => __('bot.buttons.orders'), 'human' => __('bot.buttons.sales')])
            : null;
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false
    {
        if ($incoming->type === 'photo') {
            // Not the paper form of a driver, and nothing here waits for a photo.
            return $chat->isMerchant() ? Help::person($chat, 'photo') : false;
        }

        // A driver's answer to a question about the form is theirs.
        if ($incoming->type !== 'text' || $chat->get('fix') !== null || $chat->merchants()->isEmpty()) {
            return false;
        }

        $text = $incoming->plain();

        return match (true) {
            // With any dash or none, as people type it.
            (bool) preg_match('/\bsh[\s\p{Pd}_]*(\d{6})[\s\p{Pd}_]*([0-9a-z]{4})\b/u', Digits::latin($text), $found) => $this->truck($chat, strtoupper("SH-{$found[1]}-{$found[2]}")),
            in_array($text, (array) __('bot.words.stop'), true) && $chat->isMerchant() => $this->quiet($chat),
            array_intersect(preg_split('/[\s،,]+/u', $text) ?: [], (array) __('bot.words.orders')) !== [] => $this->button($chat, 'orders', ''),
            default => false,
        };
    }

    public function button(Chat $chat, string $action, string $value): Reply|false
    {
        // Also for someone we do not know yet: the request makes them a merchant.
        if ($action === 'quote') {
            return $this->quote->start($chat);
        }

        if ($action === 'driver') {
            $chat->put('as', 'driver');

            return false;
        }

        if ($chat->merchants()->isEmpty()) {
            return false;
        }

        // Whoever looks at their shipments is here as a merchant again.
        if (in_array($action, ['orders', 'requests', 'request', 'truck'], true)) {
            $chat->put('as', null);
        }

        return match ($action) {
            'orders' => MerchantCards::orders($chat->merchants(), self::driverButton($chat)),
            'requests' => $this->requests($chat),
            'request' => ($quote = self::quote($chat, $value)) ? MerchantCards::request($quote) : $this->requests($chat),
            'truck' => $this->truck($chat, $value),
            'receipt' => $this->receipt($chat, $value),
            'quiet' => $this->quiet($chat),
            'news' => $this->news($chat),
            default => false,
        };
    }

    private function requests(Chat $chat): Reply
    {
        return MerchantCards::requests($chat->merchants(), self::driverButton($chat), $chat->merchants()->contains(fn (Organization $company): bool => MerchantOrders::of($company)->isNotEmpty()));
    }

    /** A request of their own companies, by its number. */
    public static function quote(Chat $chat, string $reference): ?QuoteRequest
    {
        return $chat->merchants()->map(fn (Organization $company): ?QuoteRequest => MerchantAccount::request($company, $reference))->filter()->first();
    }

    private function truck(Chat $chat, string $tracking): Reply
    {
        [$company, $trip] = $this->find($chat, $tracking);

        return $company && $trip ? MerchantCards::truck($company, $trip) : MerchantCards::orders($chat->merchants(), self::driverButton($chat))->after(__('bot.buyer.unknown'));
    }

    private function receipt(Chat $chat, string $tracking): Reply
    {
        [, $trip] = $this->find($chat, $tracking);
        $paper = $trip?->paper(ShipmentPaperKind::Receipt);

        if (! $trip || ! $paper?->photo()) {
            return $this->truck($chat, $tracking);
        }

        return Reply::text(__('bot.buyer.receipt', ['number' => $trip->tracking_no]))->withImage(ReceiptLink::to($paper))
            ->buttons(["buy.truck:{$trip->tracking_no}" => __('bot.buttons.truck'), 'buy.orders' => __('bot.buttons.orders'), 'human' => __('bot.buttons.sales')]);
    }

    private function quiet(Chat $chat): Reply
    {
        $chat->conversation->update(['updates_opt_out_at' => now()]);

        return Reply::text(__('bot.buyer.quiet'))->buttons(['buy.news' => __('bot.buttons.updates_on'), 'buy.orders' => __('bot.buttons.orders')]);
    }

    private function news(Chat $chat): Reply
    {
        $chat->conversation->update(['updates_opt_out_at' => null]);

        return Reply::text(__('bot.buyer.news_on'))->buttons(['buy.orders' => __('bot.buttons.orders')]);
    }

    /** @return array{0: Organization|null, 1: Shipment|null} one of their own trucks, whoever types the number */
    private function find(Chat $chat, string $tracking): array
    {
        foreach ($chat->merchants() as $company) {
            if ($trip = MerchantOrders::truck($company, $tracking)) {
                return [$company, $trip];
            }
        }

        return [null, null];
    }

    /** Someone who buys may also drive: the button for that, only where our drivers come from (ADR 0022). */
    private static function driverButton(Chat $chat): ?string
    {
        return match (true) {
            $chat->driver() !== null => 'driver',
            $chat->mayBeDriver() => 'register',
            default => null,
        };
    }
}
