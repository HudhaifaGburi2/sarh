<?php

namespace App\WhatsApp\Bot;

use App\Enums\DriverStatus;
use App\Enums\PaperState;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Loads\LeaveLoad;
use App\Loads\LoadBoard;
use App\Models\Shipment;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\Papers\TripPapers;
use App\Shipments\RecordPosition;
use App\Shipments\TripRules;
use App\Support\Position;
use App\Support\Refused;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;

/**
 * The trip the driver is on: one button for the next step, the photos of its papers, where
 * the truck is, and the way out before loading.
 */
final class Trip implements Flow
{
    /** A receipt forgotten at the customer can still be sent for this long. */
    private const RECEIPT_DAYS = 14;

    public function __construct(
        private readonly MoveShipment $move,
        private readonly LeaveLoad $leave,
        private readonly SendPaper $paper,
        private readonly RecordPosition $position,
        private readonly Photos $photos,
    ) {}

    public function prefix(): string
    {
        return 'trip';
    }

    public function current(Chat $chat): ?Reply
    {
        $trip = $this->live($chat);

        return $trip ? Cards::trip($trip) : null;
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false
    {
        return match ($incoming->type) {
            'photo' => $this->photo($chat, $incoming),
            'location' => $this->located($chat, $incoming),
            default => false,
        };
    }

    public function button(Chat $chat, string $action, string $value): Reply|false
    {
        $trip = $this->withPapers($chat);
        [$tracking, $key] = explode(':', $value, 2) + [1 => ''];

        // An old button of a trip that is over: show what is going on now.
        if ($trip?->tracking_no !== $tracking) {
            return false;
        }

        if (in_array($action, ['certificate', 'weigh_slip', 'receipt'], true)) {
            $photo = $chat->photo($key);
            $reply = $photo !== null ? $this->keep($chat, $trip, ShipmentPaperKind::from($action), $photo) : false;
            // Only now: when Meta was busy, the same tap is handled again.
            $chat->forgetPhoto($key);

            return $reply;
        }

        if (! $trip->status->isLive()) {
            return false;
        }

        try {
            return match (true) {
                $action === 'slip' => $this->askWeighSlip($chat, $trip),
                $action === 'leave' => $this->sure($trip),
                $action === 'drop' => $this->drop($chat, $trip),
                // One tap on "I have no receipt" must not end the trip of a truck that is still full.
                $action === 'unsigned' => Reply::text(__('bot.trip.unsigned'))
                    ->buttons(["trip.delivered:{$tracking}" => __('bot.buttons.yes_delivered'), 'menu' => __('bot.buttons.no')]),
                ($step = ShipmentStatus::tryFrom($action)) !== null => $this->step($chat, $trip, $step),
                default => Cards::trip($trip),
            };
        } catch (Refused $refused) {
            return Cards::trip($trip->refresh())->after($refused->text());
        }
    }

    // Papers ------------------------------------------------------------------------

    private function askWeighSlip(Chat $chat, Shipment $trip): Reply
    {
        if (TripPapers::weighSlip($trip) !== PaperState::Wanted) {
            return Cards::trip($trip);
        }

        $chat->expectWeighSlip();

        return Reply::text(__('bot.trip.weigh_slip_send'))->buttons(Navigation::back('menu'));
    }

    /** The trip waits for one paper: that is the photo. Otherwise we ask, and never pay AI to guess. */
    private function photo(Chat $chat, Incoming $incoming): Reply|false
    {
        $trip = $this->withPapers($chat);

        $certificate = $trip ? TripPapers::certificate($trip) : PaperState::None;
        // The manufacturer's file came first: the card still asks for the driver's own copy, until they drive off.
        $isOptional = $certificate === PaperState::Optional;
        $wantsCertificate = ($trip?->status === ShipmentStatus::AtLoading && in_array($certificate, [PaperState::Wanted, PaperState::Again], true))
            || ($isOptional && ! $trip->status->isAfter(ShipmentStatus::Departed));
        $wantsReceipt = $trip?->status === ShipmentStatus::Arrived;
        $hasNamedOne = $chat->expected() !== null;
        $slip = $trip?->status->isLive() ? TripPapers::weighSlip($trip) : PaperState::None;

        if ($trip && $slip === PaperState::Wanted && $chat->expectsWeighSlip()) {
            $chat->put('paper', null);

            return $this->keep($chat, $trip, ShipmentPaperKind::WeighSlip, (string) $incoming->mediaId);
        }

        // The driver has just said which of their own papers comes. When the trip waits for one too, we ask.
        if (! $trip || ($hasNamedOne && ! $wantsCertificate && ! $wantsReceipt)) {
            return false;
        }

        $chat->put('paper', null);
        $mediaId = (string) $incoming->mediaId;

        if ($wantsCertificate && ! $hasNamedOne) {
            $this->photos->busy($incoming->id);

            return $this->keep($chat, $trip, ShipmentPaperKind::Certificate, $mediaId);
        }

        if ($wantsReceipt && ! $hasNamedOne) {
            return $this->keep($chat, $trip, ShipmentPaperKind::Receipt, $mediaId);
        }

        // The likeliest first: with "one of my papers" there is room for two.
        $mayBe = array_filter([
            'receipt' => ! $trip->status->isLive() || TripRules::isAtCustomer($trip),
            'weigh_slip' => in_array($slip, [PaperState::Wanted, PaperState::Sent], true),
            'certificate' => $trip->status->isLive() && $trip->needsCertificate() && ($isOptional || ! $trip->certificate?->isConfirmed()),
        ]);
        $mayBe = array_slice($wantsCertificate ? array_reverse($mayBe) : $mayBe, 0, 2);

        if ($mayBe === []) {
            return false;
        }

        $key = $chat->keepPhoto($incoming);
        $buttons = array_map(fn (string $kind): array => ["trip.{$kind}:{$trip->tracking_no}:{$key}" => __("bot.buttons.{$kind}")], array_keys($mayBe));

        return Reply::text(__('bot.trip.which_photo'))->to($incoming->id)->buttons([...array_merge(...$buttons), "reg.papers:{$key}" => __('bot.buttons.my_paper')]);
    }

    private function keep(Chat $chat, Shipment $trip, ShipmentPaperKind $kind, string $mediaId): Reply
    {
        try {
            $problem = $this->photos->bring($mediaId, fn (string $path) => ($this->paper)($trip, $kind, $path, $chat->origin()));
        } catch (Refused $refused) {
            $trip->refresh();

            return $trip->status->isLive() ? Cards::trip($trip)->after($refused->text()) : Reply::text($refused->text())->buttons(['human' => __('bot.buttons.human')]);
        }

        $trip->refresh();

        return match (true) {
            $problem !== null => $problem,
            $trip->status->isLive() => Cards::trip($trip)->after(__('bot.trip.photo_saved')),
            default => Cards::delivered($trip)->after(__('bot.trip.photo_saved')),
        };
    }

    /** WhatsApp's own "send location": kept while the truck is on the road, and only then. */
    private function located(Chat $chat, Incoming $incoming): Reply|false
    {
        $trip = $this->live($chat);

        if (! $trip || ! $incoming->location) {
            return false;
        }

        $kept = ($this->position)($trip, new Position(...$incoming->location), $chat->origin());

        return $kept ? Reply::text(__('bot.trip.located'))->buttons(["trip.show:{$trip->tracking_no}" => __('bot.buttons.my_trip')]) : false;
    }

    // Steps -------------------------------------------------------------------------

    private function step(Chat $chat, Shipment $trip, ShipmentStatus $to): Reply
    {
        $isNew = $to->isAfter($trip->status);
        $trip = ($this->move)($trip, $to, $chat->origin())->refresh();

        return match (true) {
            ! $trip->status->isLive() => Cards::delivered($trip),
            $isNew => Cards::trip($trip)->after(__('bot.trip.saved')),
            default => Cards::trip($trip),
        };
    }

    private function sure(Shipment $trip): Reply
    {
        $load = $trip->announcement;

        if (! $load || TripRules::isLoaded($trip)) {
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

    private function live(Chat $chat): ?Shipment
    {
        $driver = $chat->driver();

        return $driver?->status === DriverStatus::Approved ? $driver->liveTrip() : null;
    }

    /** The trip they are on, or the last one while its receipt is still missing. */
    private function withPapers(Chat $chat): ?Shipment
    {
        $driver = $chat->driver();

        if ($driver?->status !== DriverStatus::Approved) {
            return null;
        }

        if ($trip = $driver->liveTrip()) {
            return $trip;
        }

        $last = $driver->shipments()->where('status', ShipmentStatus::Delivered)->where('delivered_at', '>', now()->subDays(self::RECEIPT_DAYS))->latest('delivered_at')->first();

        return $last && TripPapers::receipt($last) === PaperState::Wanted ? $last : null;
    }
}
