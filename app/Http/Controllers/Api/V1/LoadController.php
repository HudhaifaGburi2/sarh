<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DriverLoadResource;
use App\Http\Resources\TripResource;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Loads\LoadBoard;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The loads an approved driver sees, and their place on one. */
class LoadController extends Controller
{
    use ForApprovedDriver;

    public function index(Request $request): AnonymousResourceCollection
    {
        $driver = $this->approved($request);

        return DriverLoadResource::collection(LoadBoard::for($driver)->map(fn (Load $load): DriverLoadResource => new DriverLoadResource($load, $driver)));
    }

    public function show(Request $request, int $number): DriverLoadResource
    {
        $driver = $this->approved($request);

        return (new DriverLoadResource($this->announced($driver, $number), $driver))->withRefusal();
    }

    /** Takes a place. When none is free the answer is 409 "full", and the driver may wait instead. */
    public function take(Request $request, int $number, AcceptLoad $accept): TripResource
    {
        $driver = $this->approved($request);
        $place = $accept($this->announced($driver, $number), $driver, $this->origin($request));

        return new TripResource($place->shipment()->with(TripResource::RELATIONS)->firstOrFail());
    }

    public function wait(Request $request, int $number, JoinWaitingList $join): DriverLoadResource
    {
        $driver = $this->approved($request);
        $join($load = $this->announced($driver, $number), $driver, $this->origin($request));

        return (new DriverLoadResource($load->refresh(), $driver))->withRefusal();
    }

    /** Gives up a place, turns down an offer, or stops waiting. */
    public function leave(Request $request, int $number, LeaveLoad $leave): DriverLoadResource
    {
        $driver = $this->approved($request);
        $load = $this->announced($driver, $number);

        if (($place = LoadBoard::place($load, $driver)) instanceof LoadPlace) {
            $leave($place, $this->origin($request));
        }

        return (new DriverLoadResource($load->refresh(), $driver))->withRefusal();
    }

    private function announced(Driver $driver, int $number): Load
    {
        return LoadBoard::find($driver, $number) ?? abort(404, __('driver.load.gone'));
    }
}
