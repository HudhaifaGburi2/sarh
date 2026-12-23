<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TripResource;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Support\Position;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The trip the driver is on. */
class TripController extends Controller
{
    use ForApprovedDriver;

    public function current(Request $request): TripResource|JsonResponse
    {
        $trip = $this->approved($request)->shipments()->live()->with(TripResource::RELATIONS)->first();

        return $trip ? new TripResource($trip) : response()->json(['data' => null]);
    }

    /** "I arrived", "I crossed": the steps in App\Shipments\TripRules that are the driver's. */
    public function step(Request $request, string $tracking, MoveShipment $move): TripResource
    {
        $trip = $this->approved($request)->shipments()->where('tracking_no', $tracking)->firstOrFail();
        $data = $request->validate([
            'step' => ['required', Rule::enum(ShipmentStatus::class)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);
        $position = isset($data['latitude'], $data['longitude'])
            ? new Position((float) $data['latitude'], (float) $data['longitude'], isset($data['accuracy']) ? (int) round((float) $data['accuracy']) : null)
            : null;

        $move($trip, ShipmentStatus::from($data['step']), $this->origin($request), $position);

        return new TripResource($trip->refresh()->load(TripResource::RELATIONS));
    }

    /** A photo of a paper of the trip. The driver goes on at once; it is read afterwards. */
    public function paper(Request $request, string $tracking, ShipmentPaperKind $paper, SendPaper $send): TripResource
    {
        $trip = $this->approved($request)->shipments()->where('tracking_no', $tracking)->firstOrFail();
        $send($trip, $paper, $request->file('file'), $this->origin($request));

        return new TripResource($trip->refresh()->load(TripResource::RELATIONS));
    }
}
