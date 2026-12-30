<?php

namespace App\Http\Resources;

use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Enums\PaperState;
use App\Enums\ShipmentStatus;
use App\Loads\GroupMessage;
use App\Loads\LeaveLoad;
use App\Models\Shipment;
use App\Models\Site;
use App\Shipments\Papers\TripPapers;
use App\Shipments\RecordPosition;
use App\Shipments\TripRules;
use App\Shipments\TripTimeline;
use App\Support\Phone;
use App\Support\Weight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The driver's own trip: now with the names of the places and whom to call there.
 *
 * @mixin Shipment
 */
class TripResource extends JsonResource
{
    public const RELATIONS = ['product', 'loadingSite', 'destination', 'events', 'announcement', 'certificate', 'weighSlip', 'papers', 'clearances.border', 'clearances.broker'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Shipment $trip */
        $trip = $this->resource;
        $next = TripRules::next($trip);
        $canLeave = $trip->announcement !== null && ! TripRules::isLoaded($trip);

        return [
            'tracking_no' => $trip->tracking_no,
            'load' => $trip->load_id,
            'product' => $trip->product->localized('name')->text,
            'weight' => Weight::label($trip->planned_kg),
            'loading_on' => $trip->announcement ? GroupMessage::dates($trip->announcement, app()->getLocale()) : $trip->planned_loading_on?->locale(app()->getLocale() === 'ar' ? 'ar_IQ' : 'en')->translatedFormat('j F'),
            // A cargo company's pay goes to the company, and we do not tell its driver how much.
            'pay' => $trip->carrier_id !== null ? null : DriverLoadResource::pay($trip->driver_fee, $trip->driver_fee_currency, $trip->driver_rate, $trip->isFeeEstimated()),
            'plate' => $trip->plate,
            'from' => $this->site($trip->loadingSite),
            'to' => $this->site($trip->destination),
            'status' => ['value' => $trip->status->value, 'label' => $trip->status->label()],
            'next' => $next ? ['value' => $next->value, 'label' => __("driver.trip.steps.{$next->value}")] : null,
            // Every button of this road in its order, so that the app goes on without internet (outbox.js).
            'road' => array_map(fn (ShipmentStatus $step): array => ['value' => $step->value, 'label' => __("driver.trip.steps.{$step->value}")], TripRules::buttons($trip)),
            'needs_certificate' => $trip->needsCertificate(),
            'certificate' => $this->certificate($trip),
            'weigh_slip' => ($slip = TripPapers::weighSlip($trip)) === PaperState::None ? null : ['state' => $slip->value, 'text' => __("driver.trip.weigh_slip.{$slip->value}")],
            'receipt' => ($receipt = TripPapers::receipt($trip)) === PaperState::None ? null : ['state' => $receipt->value],
            'customs' => $this->customs($trip),
            // The phone may say where it is.
            'locate' => RecordPosition::isWanted($trip),
            'stages' => $this->stages($trip),
            'can_leave' => $canLeave,
            'leaving_is_late' => $canLeave && app(LeaveLoad::class)->isLate($trip->announcement),
        ];
    }

    /** @return array{state: string, text: string}|null what the driver has to do about بوجر, if anything */
    private function certificate(Shipment $trip): ?array
    {
        $state = TripPapers::certificate($trip);

        return $state === PaperState::None ? null : ['state' => $state->value, 'text' => __("driver.trip.certificate.{$state->value}")];
    }

    /** @return array{state: string, title: string, text: string, number: string|null, contact: string|null, phone: string|null}|null for a truck that waits at the border, or whose papers are cleared before it gets there */
    private function customs(Shipment $trip): ?array
    {
        $clearance = $trip->clearances->where('direction', CustomsDirection::Export)->where('status', '!=', ClearanceStatus::Cancelled)->last();
        $isCleared = $clearance?->status === ClearanceStatus::Cleared;

        if (! $clearance || $trip->status->isAfter(ShipmentStatus::CustomsCleared) || ! ($isCleared ? TripRules::isLoaded($trip) : $trip->status === ShipmentStatus::AtBorder)) {
            return null;
        }

        $state = $isCleared ? 'cleared' : 'working';

        return [
            'state' => $state,
            'title' => __('customs.app.title', ['border' => $clearance->border->name]),
            'text' => __("customs.app.{$state}"),
            'number' => $clearance->declaration_no,
            'contact' => $clearance->broker?->name,
            'phone' => $clearance->broker?->contact_phone_e164 ? Phone::international($clearance->broker->contact_phone_e164) : null,
        ];
    }

    /** @return array<string, string|null> */
    private function site(Site $site): array
    {
        return [
            'name' => $site->name,
            'place' => GroupMessage::place($site, app()->getLocale()),
            'contact' => $site->contact_name,
            'phone' => $site->contact_phone_e164 ? Phone::international($site->contact_phone_e164) : null,
            'map' => $site->mapUrl(),
        ];
    }

    /** @return list<array{value: string, label: string, at: string|null, state: string}> */
    private function stages(Shipment $trip): array
    {
        return array_map(fn (array $step): array => [
            'value' => $step['stage']->value, 'label' => $step['stage']->label(), 'at' => $step['at']?->toIso8601String(), 'state' => $step['state'],
        ], TripTimeline::of($trip));
    }
}
