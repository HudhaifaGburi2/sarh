<?php

namespace App\Http\Resources;

use App\Drivers\DriverProfile;
use App\Drivers\HomeCountry;
use App\Drivers\Reading\DriverPapers;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\PaymentMethod;
use App\Loyalty\Points;
use App\Loyalty\Program;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the driver app knows about its driver. ID numbers go out masked, and photos only as
 * "received": a lost, unlocked phone must not hand over the driver's papers. The one exception
 * is a paper just read from a photo, shown in full until the driver confirms it (ADR 0010).
 *
 * @mixin Driver
 */
class DriverProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Driver $driver */
        $driver = $this->resource;
        $vehicle = $driver->vehicle;
        $private = $driver->privateDetails;

        return [
            // Whose steps wait on this phone (outbox.js): says nothing about the driver.
            'key' => substr(hash_hmac('sha256', "driver:{$driver->id}", (string) config('app.key')), 0, 16),
            'phone' => Phone::international((string) $driver->user->phone_e164),
            'status' => $driver->status->value,
            'reason' => $driver->rejection_reason,
            'country' => $driver->country_iso3,
            'editable' => $driver->status->isEditable(),
            'available' => $driver->is_available,
            'company' => $driver->organization?->name,
            'plate' => $vehicle?->plate(),
            'missing' => DriverProfile::blocking($driver),
            'loyalty' => $this->loyalty($driver),
            // null for who drives for a company: the company is paid. A name is no use to the driver without its beginning.
            'pay' => DriverProfile::choosesPay($driver) ? [
                'method' => $driver->pay_method?->value, 'label' => $driver->pay_method?->getLabel(), 'account' => $driver->pay_method === PaymentMethod::Transfer ? $private?->pay_account : $private?->masked(DriverPrivateDetail::PAY),
            ] : null,
            'personal' => [
                'full_name' => $driver->full_name,
                'birth_date' => $driver->birth_date?->format('Y-m-d'),
                'birth_place' => $driver->birth_place,
                'governorate' => $driver->governorate?->value,
                'licence_class' => $driver->licence_class,
                'licence_expires_on' => $driver->licence_expires_on?->format('Y-m-d'),
                'passport_expires_on' => $driver->passport_expires_on?->format('Y-m-d'),
            ],
            'masked' => collect(DriverPrivateDetail::NUMBERS)
                ->mapWithKeys(fn (string $field): array => [$field => $field === 'address' ? (filled($private?->address) ? '••••' : null) : $private?->masked($field)]),
            'truck' => [
                'ownership' => $vehicle?->ownership->value,
                'organization_id' => $vehicle?->organization_id,
                'owner_name' => $vehicle?->owner_name,
                'plate_number' => $vehicle?->plate_number,
                'plate_letter' => $vehicle?->plate_letter,
                'plate_region_code' => $vehicle?->plate_region_code,
                'trailer_plate' => $vehicle?->trailer_plate,
                'make' => $vehicle?->make,
                'colour' => $vehicle?->colour,
                'model_year' => $vehicle?->model_year,
                'chassis_no' => $vehicle?->chassis_no,
                'registration_no' => $vehicle?->registration_no,
                'registration_expires_on' => $vehicle?->registration_expires_on?->format('Y-m-d'),
                'insurance_expires_on' => $vehicle?->insurance_expires_on?->format('Y-m-d'),
                'tank_capacity_l' => $vehicle?->tank_capacity_l,
                'is_heated' => $vehicle?->is_heated,
            ],
            'work' => [
                'products' => $driver->products->modelKeys(),
                'countries' => $driver->destinations(),
                // null when there is nothing to choose: a Syrian's truck is a flatbed, and a shared truck is not one driver's to change.
                'body' => $driver->country_iso3 === HomeCountry::IRAQ && $vehicle?->drivers()->count() === 1 ? $vehicle->body->value : null,
            ],
            'documents' => collect(DriverDocument::cases())
                ->mapWithKeys(fn (DriverDocument $document): array => [$document->value => $driver->document($document) !== null]),
            'can_add' => collect(DriverDocument::cases())->filter(fn (DriverDocument $document): bool => DriverProfile::canAdd($driver, $document))->map->value->values(),
            'readings' => (object) app(DriverPapers::class)->forDriver($driver),
        ];
    }

    /** @return array{points: string, level: string}|null null until the program is open and the driver is approved */
    private function loyalty(Driver $driver): ?array
    {
        $program = app(Program::class);

        return $program->isOpen() && $driver->status === DriverStatus::Approved
            ? ['points' => Points::text(Points::of($driver)), 'level' => $program->standing($driver)->level->name()] : null;
    }
}
