<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DriverLoadResource;
use App\Http\Resources\PastTripResource;
use App\Http\Resources\TripResource;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\RecordPosition;
use App\Support\Position;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The trip the driver is on, and the ones behind them. */
class TripController extends Controller
{
    use ForApprovedDriver;

    /** Trips in the driver's history. The total they are owed counts all of them. */
    private const HISTORY = 50;

    public function current(Request $request): TripResource|JsonResponse
    {
        $trip = $this->approved($request)->shipments()->live()->with(TripResource::RELATIONS)->first();

        return $trip ? new TripResource($trip) : response()->json(['data' => null]);
    }

    /** "I arrived", "I crossed": the steps in App\Shipments\TripRules that are the driver's. */
    public function step(Request $request, string $tracking, MoveShipment $move): TripResource
    {
        $trip = $this->approved($request)->shipments()->where('tracking_no', $tracking)->firstOrFail();
        $data = $request->validate(['step' => ['required', Rule::enum(ShipmentStatus::class)]]);
        $move($trip, ShipmentStatus::from($data['step']), $this->origin($request), $this->position($request, 'nullable'));

        return new TripResource($trip->refresh()->load(TripResource::RELATIONS));
    }

    /** A photo of a paper of the trip. The driver goes on at once; it is read afterwards. */
    public function paper(Request $request, string $tracking, ShipmentPaperKind $paper, SendPaper $send): TripResource
    {
        $trip = $this->approved($request)->shipments()->where('tracking_no', $tracking)->firstOrFail();
        $send($trip, $paper, $request->file('file'), $this->origin($request));

        return new TripResource($trip->refresh()->load(TripResource::RELATIONS));
    }

    /** Where the truck is. The phone needs a moment to know, so this comes after the step it belongs to. */
    public function locate(Request $request, string $tracking, RecordPosition $record): Response
    {
        $trip = $this->approved($request)->shipments()->where('tracking_no', $tracking)->firstOrFail();
        $record($trip, $this->position($request, 'required'), $this->origin($request));

        return response()->noContent();
    }

    /** The driver's trips that are over, the newest first, and what they are still owed. */
    public function history(Request $request): AnonymousResourceCollection
    {
        $driver = $this->approved($request);
        $over = $driver->shipments()->whereIn('status', [ShipmentStatus::Delivered, ShipmentStatus::Closed, ShipmentStatus::Cancelled]);
        $trips = (clone $over)->with(PastTripResource::RELATIONS)->latest('assigned_at')->latest('id')->limit(self::HISTORY)->get();
        $owed = $driver->shipments()->payDue()->whereNull('carrier_id')->groupBy('driver_fee_currency')->selectRaw('driver_fee_currency, SUM(driver_fee - driver_paid) AS owed')
            ->pluck('owed', 'driver_fee_currency')->map(fn (string $amount, string $currency): ?array => DriverLoadResource::pay($amount, $currency))->values();

        return PastTripResource::collection($trips)->additional([
            'delivered' => $driver->shipments()->whereIn('status', [ShipmentStatus::Delivered, ShipmentStatus::Closed])->count(),
            'owed' => $owed,
        ]);
    }

    private function position(Request $request, string $rule): ?Position
    {
        $data = $request->validate([
            'latitude' => [$rule, 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => [$rule, 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        return isset($data['latitude'], $data['longitude'])
            ? new Position((float) $data['latitude'], (float) $data['longitude'], isset($data['accuracy']) ? (int) round((float) $data['accuracy']) : null)
            : null;
    }
}
