<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Loads\RunLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Shipment;
use App\Shipments\CancelShipment;
use App\Shipments\TripRules;
use App\Support\Origin;
use App\Support\Refused;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What staff do with an order: requested › confirmed › in progress › completed, or cancelled. Its announcements and
 * trucks follow. All its loads are locked before the order, then places and shipments, as everywhere.
 */
final class RunOrder
{
    public function __construct(private readonly RunLoad $loads) {}

    /** The client agreed: trucks may be sent. */
    public function confirm(Order $order, Origin $by): Order
    {
        return $this->change($order, function (Order $order): void {
            self::assertIs($order, $order->status === OrderStatus::Requested);
            $order->update(['status' => OrderStatus::Confirmed]);
        });
    }

    /** Everything came. Bookings that are still open are closed, and drafts dropped. Never while a truck is on its way. */
    public function complete(Order $order, Origin $by): Order
    {
        return $this->change($order, function (Order $order, Collection $loads) use ($by): void {
            self::assertIs($order, $order->status->isOpen());
            $moving = $order->shipments()->whereIn('status', [ShipmentStatus::Planned, ...ShipmentStatus::live()])->count();

            if ($moving > 0) {
                throw new Refused(Refusal::OrderMoving, ['count' => $moving]);
            }

            $loads->filter(fn (Load $load): bool => $load->status->isRunning())->each(fn (Load $load) => $this->loads->close($load));
            $loads->filter(fn (Load $load): bool => $load->status->isPrivate())->each(fn (Load $load) => $this->loads->cancel($load, $by, OrderStatus::Completed->getLabel()));
            $order->update(['status' => OrderStatus::Completed]);
        });
    }

    /** Closed or called off by mistake, or the client wants more. Loads and trucks that were cancelled stay so. */
    public function reopen(Order $order, Origin $by): Order
    {
        return $this->change($order, function (Order $order): void {
            self::assertIs($order, in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true));
            $hasTrips = $order->shipments()->where('status', '!=', ShipmentStatus::Cancelled)->exists();
            $order->update(['status' => $hasTrips ? OrderStatus::InProgress : OrderStatus::Confirmed]);
        });
    }

    /** Calls it off: announcements end, trucks not loaded yet stand down with the reason, loaded ones finish their trip. */
    public function cancel(Order $order, Origin $by, string $reason): Order
    {
        return $this->change($order, function (Order $order, Collection $loads) use ($by, $reason): void {
            self::assertIs($order, $order->status->isOpen() || $order->status === OrderStatus::Requested);

            // A round that is over keeps its place in the history.
            $loads->filter(fn (Load $load): bool => $load->status->isPrivate() || $load->status->isRunning() || self::hasTruckToStop($load))
                ->each(fn (Load $load) => $this->loads->cancel($load, $by, $reason));

            // Those planned by hand, without an announcement.
            Shipment::query()->where('order_id', $order->id)->whereIn('status', [ShipmentStatus::Planned, ...ShipmentStatus::live()])->whereDoesntHave('place', fn ($place) => $place->live())
                ->with(['loadingSite', 'papers', 'certificate'])->orderBy('id')->lockForUpdate()->get()
                ->reject(fn (Shipment $trip): bool => TripRules::isLoaded($trip))
                ->each(fn (Shipment $trip) => CancelShipment::apply($trip, $by, $reason));

            $order->update(['status' => OrderStatus::Cancelled]);
            activity('orders')->performedOn($order)->causedBy($by->user)->withProperties(['reason' => $reason])->event('cancelled')->log('cancelled');
        });
    }

    private static function hasTruckToStop(Load $load): bool
    {
        return $load->places()->live()->where('status', PlaceStatus::Taken)->with(['shipment.loadingSite', 'shipment.papers', 'shipment.certificate'])->get()
            ->contains(fn ($place): bool => $place->shipment !== null && ! TripRules::isLoaded($place->shipment));
    }

    private static function assertIs(Order $order, bool $isRight): void
    {
        if (! $isRight) {
            throw new Refused(Refusal::OrderClosed, ['status' => $order->status->getLabel()]);
        }
    }

    /** @param Closure(Order, Collection<int, Load>): void $do */
    private function change(Order $order, Closure $do): Order
    {
        // Asked for before the transaction, which reads everything as it is at its first plain read: that must come after the locks.
        // A load written after this is a draft, and is not announced for an order that is over.
        $ids = Load::query()->where('order_id', $order->id)->orderBy('id')->pluck('id');

        return DB::transaction(function () use ($order, $ids, $do): Order {
            $loads = $ids->map(fn (int $id): Load => Load::query()->lockForUpdate()->findOrFail($id))->toBase();
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $do($locked, $loads);

            return $locked;
        }, attempts: 3);
    }
}
