<?php

namespace App\WhatsApp\Bot;

use App\Enums\DriverStatus;
use App\Enums\ShipmentStatus;
use App\Loads\LeaveLoad;
use App\Loads\LoadBoard;
use App\Models\Shipment;
use App\Shipments\MoveShipment;
use App\Support\Refused;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;

/** The trip the driver is on: one button for the next step, and the way out before loading. */
final class Trip implements Flow
{
    public function __construct(private readonly MoveShipment $move, private readonly LeaveLoad $leave) {}

    public function prefix(): string
    {
        return 'trip';
    }

    public function current(Chat $chat): ?Reply
    {
        $driver = $chat->driver();
        $trip = $driver?->status === DriverStatus::Approved ? $driver->liveTrip() : null;

        return $trip ? Cards::trip($trip) : null;
    }

    public function input(Chat $chat, Incoming $incoming): false
    {
        return false;
    }

    public function button(Chat $chat, string $action, string $value): Reply|false
    {
        $driver = $chat->driver();
        $trip = $driver?->status === DriverStatus::Approved ? $driver->shipments()->live()->where('tracking_no', $value)->first() : null;

        // An old button of a trip that is over: show what is going on now.
        if (! $trip) {
            return false;
        }

        try {
            return match (true) {
                $action === 'leave' => $this->sure($trip),
                $action === 'drop' => $this->drop($chat, $trip),
                ($step = ShipmentStatus::tryFrom($action)) !== null => $this->step($chat, $trip, $step),
                default => false,
            };
        } catch (Refused $refused) {
            return Cards::trip($trip->refresh())->after($refused->text());
        }
    }

    private function step(Chat $chat, Shipment $trip, ShipmentStatus $to): Reply
    {
        $isNew = $to->isAfter($trip->status);
        $trip = ($this->move)($trip, $to, $chat->origin());

        return $isNew ? Cards::trip($trip->refresh())->after(__('bot.trip.saved')) : Cards::trip($trip);
    }

    private function sure(Shipment $trip): Reply
    {
        $load = $trip->announcement;

        if (! $load || ! $trip->status->isBeforeLoading()) {
            return Cards::trip($trip);
        }

        return Reply::text(__('bot.trip.sure', ['number' => $load->id]).($this->leave->isLate($load) ? "\n".__('bot.trip.late') : ''))
            ->buttons(["trip.drop:{$trip->tracking_no}" => __('bot.buttons.yes_leave'), 'menu' => __('bot.buttons.no')]);
    }

    private function drop(Chat $chat, Shipment $trip): Reply|false
    {
        $place = $trip->announcement && $trip->driver ? LoadBoard::place($trip->announcement, $trip->driver) : null;

        if (! $place) {
            return false;
        }

        ($this->leave)($place, $chat->origin());

        return Reply::text(__('bot.trip.dropped', ['number' => $trip->load_id]))->buttons(['load.list' => __('bot.buttons.loads'), 'human' => __('bot.buttons.human')]);
    }
}
