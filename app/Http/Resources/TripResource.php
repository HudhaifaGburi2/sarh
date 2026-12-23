<?php

namespace App\Http\Resources;

use App\Enums\PaperState;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Loads\GroupMessage;
use App\Loads\LeaveLoad;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\Site;
use App\Shipments\Papers\TripPapers;
use App\Shipments\RecordPosition;
use App\Shipments\TripRules;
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
    public const RELATIONS = ['product', 'loadingSite', 'destination', 'events', 'announcement', 'certificate', 'papers'];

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
            'pay' => DriverLoadResource::pay($trip->driver_fee, $trip->driver_fee_currency),
            'plate' => $trip->plate,
            'from' => $this->site($trip->loadingSite),
            'to' => $this->site($trip->destination),
            'status' => ['value' => $trip->status->value, 'label' => $trip->status->label()],
            'next' => $next ? ['value' => $next->value, 'label' => __("driver.trip.steps.{$next->value}")] : null,
            // Every button of this road in its order, so that the app goes on without internet (outbox.js).
            'road' => array_map(fn (ShipmentStatus $step): array => ['value' => $step->value, 'label' => __("driver.trip.steps.{$step->value}")], TripRules::buttons($trip)),
            'needs_certificate' => $trip->needsCertificate(),
            'certificate' => $this->certificate($trip),
            'receipt' => ($receipt = TripPapers::receipt($trip)) === PaperState::None ? null : ['state' => $receipt->value],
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

    /** @return list<array{value: string, label: string, at: string|null, state: string}> done, skipped (nobody reported it), now or todo */
    private function stages(Shipment $trip): array
    {
        $reached = $trip->events->filter(fn (ShipmentEvent $event): bool => $event->to_status !== null && in_array($event->type, [ShipmentEventType::Created, ShipmentEventType::Status], true))
            ->keyBy(fn (ShipmentEvent $event): string => (string) $event->to_status?->value);

        // Confirmed after the truck had driven on.
        if ($trip->certificate?->isConfirmed() && $late = $trip->events->firstWhere('type', ShipmentEventType::Certificate)) {
            $reached->put(ShipmentStatus::Loaded->value, $reached->get(ShipmentStatus::Loaded->value) ?? $late);
        }

        return array_map(function (ShipmentStatus $stage) use ($trip, $reached): array {
            $event = $reached->get($stage->value);

            return [
                'value' => $stage->value,
                'label' => $stage->label(),
                'at' => $event?->occurred_at->toIso8601String(),
                'state' => match (true) {
                    $stage === $trip->status => 'now',
                    $event !== null => 'done',
                    $trip->status->isAfter($stage) => 'skipped',
                    default => 'todo',
                },
            ];
        }, TripRules::stages($trip));
    }
}
