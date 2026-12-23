<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DriverStatus;
use App\Enums\Refusal;
use App\Enums\Source;
use App\Models\Driver;
use App\Models\User;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** For the driver API's routes that need an approved driver. */
trait ForApprovedDriver
{
    private function approved(Request $request): Driver
    {
        /** @var User $user */
        $user = $request->user();
        $driver = $user->driver()->with(['vehicle', 'organization', 'products'])->first();

        if ($driver?->status !== DriverStatus::Approved) {
            throw new Refused(Refusal::NotApproved);
        }

        return $driver->setRelation('user', $user);
    }

    /**
     * The Idempotency-Key header is made by the phone for each press of a button, so a request
     * sent again after a lost answer is done once. "at" is when the button was pressed.
     */
    private function origin(Request $request): Origin
    {
        $key = $request->header('Idempotency-Key');
        $data = Validator::make(['key' => $key, 'at' => $request->input('at')], ['key' => ['nullable', 'string', 'max:64'], 'at' => ['nullable', 'date']])->validate();
        /** @var User $user */
        $user = $request->user();

        return new Origin($user, Source::App, $key ? "app:{$user->id}:{$key}" : null, isset($data['at']) ? $request->date('at') : null);
    }
}
