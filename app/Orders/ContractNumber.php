<?php

namespace App\Orders;

use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Support\Countries;
use App\Support\Digits;
use App\Support\References;
use Illuminate\Support\Collection;

/**
 * SO-20270105-JOR-000003-C: the number of our contract, which ties trucks and orders to the offer they came from (ADR 0028).
 * The country and the serial are the deal: an offer that becomes a contract keeps them, and no other deal has them.
 */
final class ContractNumber
{
    private const PATTERN = '/^SO-(\d{4})(\d{2})(\d{2})-([A-Z]{3})-(\d{6})-([OC])(-R[1-9]\d?)?$/';

    /** As people type it: small letters, Arabic digits, spaces. */
    public static function clean(?string $typed): ?string
    {
        $number = strtoupper((string) preg_replace('/\s+/u', '', Digits::latin((string) $typed)));

        return $number === '' ? null : $number;
    }

    /** The number of the contract that an offer becomes today; null for a request that has no offer number. */
    public static function fromOffer(string $offer): ?string
    {
        $deal = self::deal($offer);

        return $deal ? 'SO-'.References::day(now())."-{$deal}-C" : null;
    }

    /**
     * Why this cannot be the number of the contract, in words for our staff, or null.
     *
     * @param  int|null  $merchantId  null for a company that is only now made from the request
     * @param  Order|null  $order  the order that is being edited
     */
    public static function problem(?string $typed, ?int $merchantId, ?QuoteRequest $quote = null, ?Order $order = null): ?string
    {
        $number = self::clean($typed);

        // Orders from before this rule keep what they have.
        if ($number === null || ($order && $order->merchant_id === $merchantId && $typed === $order->contract_reference)) {
            return null;
        }

        $deal = self::deal($number);

        if ($deal === null || preg_match('/-C(-R\d+)?$/', $number) !== 1) {
            return __('loads.errors.contract');
        }

        $quote ??= $order?->quoteRequest;
        $offered = $quote ? self::deal($quote->reference) : null;

        if ($offered && $offered !== $deal) {
            return __('loads.errors.contract_offer', ['offer' => $quote->reference, 'deal' => $offered]);
        }

        foreach (self::orders($deal, $order) as $other) {
            if ($other->merchant_id !== $merchantId) {
                return __('loads.errors.contract_other', ['order' => $other->reference, 'merchant' => $other->merchant->name]);
            }
            if (self::withoutRevision((string) $other->contract_reference) !== self::withoutRevision($number)) {
                return __('loads.errors.contract_same', ['order' => $other->reference, 'number' => $other->contract_reference]);
            }
        }

        $offer = $offered ? null : QuoteRequest::query()->where('reference', 'like', "SO-________-{$deal}-O")->first();

        return $offer && ! self::isOf($offer, $merchantId) ? __('loads.errors.contract_request', ['offer' => $offer->reference, 'merchant' => $offer->company]) : null;
    }

    /** @return Collection<int, Order> the other orders of the contract with this number; an old number that is not ours has to be the same */
    public static function ordersOf(?string $typed, ?Order $but = null): Collection
    {
        $number = self::clean($typed);
        $deal = $number === null ? null : self::deal($number);

        return match (true) {
            $number === null => new Collection,
            $deal !== null => self::orders($deal, $but),
            default => Order::query()->where('contract_reference', trim((string) $typed))->when($but, fn ($orders) => $orders->whereKeyNot($but->id))->oldest('id')->get()->toBase(),
        };
    }

    /** The highest serial on a contract of this country, so that the bot does not give it to someone else's offer. */
    public static function lastSerial(string $country): int
    {
        return (int) Order::query()->where('contract_reference', 'like', "SO-________-{$country}-______-C%")->pluck('contract_reference')
            ->map(fn (string $number): int => (int) substr($number, 16, 6))->max();
    }

    /** "JOR-000003" of an offer or a contract, or null when it is no number of ours. */
    private static function deal(string $number): ?string
    {
        $isOurs = preg_match(self::PATTERN, $number, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) && isset(Countries::all()[$part[4]]);

        return $isOurs ? "{$part[4]}-{$part[5]}" : null;
    }

    /** @return Collection<int, Order> the other orders of this deal, cancelled ones too: a number is never given again */
    private static function orders(string $deal, ?Order $but): Collection
    {
        return Order::query()->with('merchant')->where('contract_reference', 'like', "SO-________-{$deal}-C%")
            ->when($but, fn ($orders) => $orders->whereKeyNot($but->id))->oldest('id')->get()->toBase();
    }

    private static function isOf(QuoteRequest $offer, ?int $merchantId): bool
    {
        return $offer->organization_id === null
            ? Organization::query()->whereKey($merchantId)->where('contact_phone_e164', $offer->phone_e164)->exists()
            : $offer->organization_id === $merchantId;
    }

    private static function withoutRevision(string $number): string
    {
        return (string) preg_replace('/-R\d+$/', '', $number);
    }
}
