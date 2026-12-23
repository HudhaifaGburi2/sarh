<?php

namespace App\Drivers;

use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\OrganizationType;
use App\Enums\TruckOwnership;
use App\Events\DriverSubmitted;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Digits;
use App\Support\Images\ImageSanitizer;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a driver may write in their own file, step by step (the driver app's API). Details
 * are open while the file is a draft or was sent back; after that only the products, the
 * countries and the availability change without us.
 */
final class DriverProfile
{
    /** Typed with Arabic digits, spaces or dashes on many phones. */
    private const CODES = ['national_id', 'residence_card_no', 'licence_no', 'passport_no', 'plate_number', 'plate_letter', 'plate_region_code', 'chassis_no', 'registration_no'];

    public static function for(User $user): Driver
    {
        $driver = Driver::query()->firstOrCreate(['user_id' => $user->id]);

        return $driver->loadMissing(['vehicle', 'organization', 'privateDetails', 'products', 'media']);
    }

    /** @param array<string, mixed> $input */
    public function savePersonal(Driver $driver, array $input): void
    {
        $this->assertEditable($driver);
        $saved = $driver->privateDetails;
        $kept = fn (string $field): string => filled($saved?->getAttribute($field)) ? 'nullable' : 'required';

        $data = $this->validate($input, [
            'full_name' => ['required', 'string', 'min:6', 'max:190'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:-18 years', 'after:1930-01-01'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'governorate' => ['required', Rule::enum(Governorate::class)],
            'address' => [$kept('address'), 'nullable', 'string', 'max:300'],
            // A number already saved is shown masked; leaving the field empty keeps it.
            'national_id' => [$kept('national_id'), 'nullable', 'regex:/^\d{12}$/', self::nationalIdIsNew($driver)],
            'residence_card_no' => ['nullable', 'string', 'max:40'],
            'licence_no' => [$kept('licence_no'), 'nullable', 'string', 'max:40'],
            'licence_class' => ['nullable', 'string', 'max:30'],
            'licence_expires_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'passport_no' => ['nullable', 'string', 'max:20'],
            'passport_expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ]);

        $this->guardUnique('national_id', fn () => DB::transaction(function () use ($driver, $data): void {
            $driver->update(Arr::except($data, DriverPrivateDetail::FIELDS));
            $driver->user->update(['name' => $data['full_name']]);
            $driver->privateDetails()->updateOrCreate([], array_filter(Arr::only($data, DriverPrivateDetail::FIELDS), filled(...)));
        }));
    }

    /** @param array<string, mixed> $input */
    public function saveTruck(Driver $driver, array $input): void
    {
        $this->assertEditable($driver);
        $vehicleId = $driver->vehicle_id;

        $data = $this->validate($input, [
            'ownership' => ['required', Rule::enum(TruckOwnership::class)],
            'organization_id' => ['nullable', 'required_if:ownership,company', Rule::in(array_keys(self::carriers()))],
            'owner_name' => ['nullable', 'required_if:ownership,other', 'string', 'max:160'],
            'plate_number' => ['required', 'regex:/^\d{1,7}$/'],
            'plate_letter' => ['required', 'regex:/^\p{L}{1,3}$/u'],
            'plate_region_code' => ['required', 'regex:/^(1[1-9]|2\d)$/'],
            'trailer_plate' => ['nullable', 'string', 'max:30'],
            'make' => ['required', 'string', 'max:60'],
            'colour' => ['nullable', 'string', 'max:40'],
            'model_year' => ['nullable', 'integer', 'min:1960', 'max:'.(now()->year + 1)],
            'chassis_no' => ['nullable', 'regex:/^[A-Z0-9]{5,30}$/', Rule::unique('vehicles')->ignore($vehicleId)],
            'registration_no' => ['required', 'string', 'max:40'],
            'registration_expires_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'tank_capacity_l' => ['nullable', 'integer', 'min:1000', 'max:80000'],
            'is_heated' => ['nullable', 'boolean'],
        ]);

        $company = $data['ownership'] === TruckOwnership::Company->value ? (int) $data['organization_id'] : null;
        $data['organization_id'] = $company;
        $data['owner_name'] = $data['ownership'] === TruckOwnership::Other->value ? $data['owner_name'] : null;

        $this->guardUnique('plate_number', fn () => DB::transaction(function () use ($driver, $data, $company): void {
            // A truck shared with another driver is never rewritten from one driver's phone.
            $vehicle = $driver->vehicle && $driver->vehicle->drivers()->count() === 1 ? $driver->vehicle : new Vehicle;
            $vehicle->fill($data)->save();
            $driver->update(['vehicle_id' => $vehicle->id, 'organization_id' => $company]);
            $driver->setRelation('vehicle', $vehicle);
        }));
    }

    /** @param array<string, mixed> $input */
    public function saveWork(Driver $driver, array $input): void
    {
        abort_if($driver->status === DriverStatus::Suspended, 409, __('driver.errors.locked'));
        $products = Product::query()->published()->pluck('id')->all();

        $data = $this->validate($input, [
            'products' => [$products === [] ? 'nullable' : 'required', 'array'],
            'products.*' => ['integer', Rule::in($products)],
            'countries' => ['required', 'array'],
            'countries.*' => ['string', Rule::in(config('sarh.driver_countries'))],
        ]);

        $driver->products()->sync($data['products'] ?? []);
        $driver->syncDestinations($data['countries']);
        $driver->unsetRelation('products');
    }

    /** One photo per document: a new one replaces the old. Cleaned like catalogue photos. */
    public function saveDocument(Driver $driver, DriverDocument $document, ?UploadedFile $file): void
    {
        $this->assertEditable($driver);
        $this->validate(['file' => $file], ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:15360']]);

        /** @var UploadedFile $file */
        $path = tempnam(sys_get_temp_dir(), 'driver-doc');
        $source = $path.'.'.strtolower($file->guessExtension() ?: 'jpg');
        copy($file->getRealPath(), $source);

        try {
            $final = ImageSanitizer::available() ? app(ImageSanitizer::class)->sanitize($source)->path : $source;
        } catch (\Throwable $e) {
            @unlink($source);
            report($e);

            throw ValidationException::withMessages(['file' => __('driver.errors.file')]);
        } finally {
            @unlink($path);
        }

        $driver->addMedia($final)
            ->usingName($document->value)
            ->usingFileName($document->value.'.'.pathinfo($final, PATHINFO_EXTENSION))
            ->toMediaCollection($document->value);
        $driver->load('media');
    }

    public function submit(Driver $driver, bool $consent): void
    {
        $this->assertEditable($driver);

        if (! $consent) {
            throw ValidationException::withMessages(['consent' => __('driver.errors.consent')]);
        }

        if (self::missing($driver) !== []) {
            throw ValidationException::withMessages(['form' => __('driver.errors.incomplete')]);
        }

        $driver->update([
            'status' => DriverStatus::Submitted,
            'rejection_reason' => null,
            'consent_at' => $driver->consent_at ?? now(),
            'submitted_at' => now(),
        ]);

        DriverSubmitted::dispatch($driver);
    }

    public function setAvailability(Driver $driver, bool $available): void
    {
        abort_unless($driver->status === DriverStatus::Approved, 409, __('driver.errors.locked'));
        $driver->update(['is_available' => $available]);
    }

    /**
     * What is still needed before the file can be sent: step names, and required photos.
     *
     * @return list<string>
     */
    public static function missing(Driver $driver): array
    {
        $missing = self::missingDetails($driver);

        foreach (DriverDocument::cases() as $document) {
            if ($document->isRequired() && ! $driver->document($document)) {
                $missing[] = $document->value;
            }
        }

        return $missing;
    }

    /** @return list<string> personal, truck or work: the steps with something left to fill in */
    public static function missingDetails(Driver $driver): array
    {
        $private = $driver->privateDetails;

        return array_keys(array_filter([
            'personal' => blank($driver->full_name) || ! $driver->birth_date || ! $driver->governorate || ! $driver->licence_expires_on
                || blank($private?->national_id) || blank($private->licence_no) || blank($private->address),
            'truck' => ! $driver->vehicle || ! $driver->vehicle->registration_expires_on || blank($driver->vehicle->registration_no),
            'work' => $driver->destinations() === [],
        ]));
    }

    /** @return array<int, string> partner cargo companies a driver can choose: id => name */
    public static function carriers(): array
    {
        return Organization::query()->approved(OrganizationType::Carrier)->orderBy('name')->pluck('name', 'id')->all();
    }

    private function assertEditable(Driver $driver): void
    {
        abort_unless($driver->status->isEditable(), 409, __('driver.errors.locked'));
    }

    private static function nationalIdIsNew(Driver $driver): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($driver): void {
            if (filled($value) && DriverPrivateDetail::isTaken((string) $value, $driver->id)) {
                $fail(__('driver.errors.taken'));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, mixed>
     */
    private function validate(array $input, array $rules): array
    {
        foreach ($input as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $value = in_array($key, self::CODES, true) ? mb_strtoupper((string) preg_replace('/[\s\-]+/u', '', Digits::latin($value))) : $value;
                $input[$key] = $value === '' ? null : $value;
            }
        }

        return Validator::make($input, $rules, [
            'required' => __('driver.errors.required'),
            'required_if' => __('driver.errors.required'),
            'unique' => __('driver.errors.taken'),
            'max' => __('driver.errors.long'),
            'in' => __('driver.errors.choose'),
            'enum' => __('driver.errors.choose'),
            'national_id.regex' => __('driver.errors.national_id'),
            'plate_region_code.regex' => __('driver.errors.region_code'),
            'birth_date.before' => __('driver.errors.age'),
            'after' => __('driver.errors.expired'),
            'full_name.min' => __('driver.errors.full_name'),
            'file.max' => __('driver.errors.file_size'),
            'file' => __('driver.errors.file'),
            'mimes' => __('driver.errors.file'),
            'uploaded' => __('driver.errors.file_size'),
            ...array_fill_keys(['regex', 'string', 'integer', 'min', 'date_format', 'array', 'boolean', 'numeric', 'tank_capacity_l.max', 'model_year.max'], __('driver.errors.check')),
        ])->validate();
    }

    /** Two phones sending the same number in the same second: the database refuses the second. */
    private function guardUnique(string $field, Closure $save): void
    {
        try {
            $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$field => __('driver.errors.taken')]);
        }
    }
}
