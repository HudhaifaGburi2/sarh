<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Enums\Refusal;
use App\Models\Order;
use App\Models\Site;
use App\Support\Refused;
use Illuminate\Support\Collection;

/**
 * A contract is made for one factory: all its orders, their loads and their trucks are loaded there (ADR 0029). Each order
 * keeps the factory, and this class keeps the orders of one contract the same. An order without a contract gets its
 * factory from its first load.
 */
final class ContractFactory
{
    /** Where this order is loaded, or null as long as nothing decided it. */
    public static function of(Order $order): ?Site
    {
        return $order->loadingSite ?? self::ofContract($order->contract_reference);
    }

    public static function ofContract(?string $contract): ?Site
    {
        return self::others($contract)->first()?->loadMissing('loadingSite')->loadingSite;
    }

    /** Why the order cannot have this factory, in words for our staff, or null. An order that nothing left for yet moves along: see share(). */
    public static function problem(int $site, ?string $contract, ?Order $order = null): ?string
    {
        $other = self::others($contract, $order)->first(fn (Order $other): bool => $other->loading_site_id !== $site && $other->hasTrucks());

        return $other ? __('loads.errors.factory_contract', ['site' => (string) $other->loadMissing('loadingSite')->loadingSite?->name, 'order' => $other->reference]) : null;
    }

    /** Loads or trucks have gone out for the contract. */
    public static function isFixed(Order $order): bool
    {
        return $order->hasTrucks() || self::others($order->contract_reference, $order)->contains(fn (Order $other): bool => $other->hasTrucks());
    }

    /** After staff chose the factory of an order: the other orders of its contract that nothing left for yet follow. */
    public static function share(Order $order): void
    {
        if ($order->loading_site_id !== null) {
            ContractNumber::ordersOf($order->contract_reference, $order)
                ->filter(fn (Order $other): bool => $other->loading_site_id !== $order->loading_site_id && ! $other->hasTrucks())
                ->each(fn (Order $other) => $other->update(['loading_site_id' => $order->loading_site_id]));
        }
    }

    /**
     * A load goes out or a truck starts at this place. Called with the order locked.
     *
     * @throws Refused when the contract is loaded elsewhere
     */
    public static function settle(Order $order, int $site): void
    {
        $factory = self::of($order);

        if ($factory && $factory->id !== $site) {
            throw new Refused(Refusal::OtherFactory, ['site' => $factory->name]);
        }

        if ($order->loading_site_id === null) {
            $order->update(['loading_site_id' => $site]);
        }
    }

    /** @return Collection<int, Order> the other orders of the contract that say where they are loaded */
    private static function others(?string $contract, ?Order $order = null): Collection
    {
        return ContractNumber::ordersOf($contract, $order)->filter(fn (Order $other): bool => $other->loading_site_id !== null && $other->status !== OrderStatus::Cancelled);
    }
}
