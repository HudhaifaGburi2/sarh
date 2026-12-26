<?php

namespace App\Drivers;

use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\OrganizationType;
use App\Enums\PaymentMethod;
use App\Enums\ProductFamily;
use App\Enums\TruckBody;
use App\Enums\TruckOwnership;
use App\Events\DriverPaperRenewed;
use App\Events\DriverSubmitted;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Digits;
use App\Support\PaperPhoto;
use App\Support\PersonName;
use Closure;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;

/**
 * What a driver may write in their own file, step by step (the driver app's API). Details
 * are open while the file is a draft or was sent back; after that only the products, the
 * countries, the availability and the way to be paid change without us.
 */
final class DriverProfile
{
    public const RELATIONS = ['vehicle', 'organization', 'privateDetails', 'products', 'media', 'readings'];

    /** Typed with Arabic digits, spaces or dashes on many phones. */
    private const CODES = ['national_id', 'residence_card_no', 'licence_no', 'passport_no', 'plate_number', 'plate_letter', 'plate_region_code', 'chassis_no', 'registration_no', 'model_year'];

    public static function for(User $user): Driver
    {
        $driver = Driver::query()->firstOrCreate(['user_id' => $user->id]);

        return $driver->loadMissing(self::RELATIONS);
    }

    /** @param array<string, mixed> $input */
    public function savePersonal(Driver $driver, array $input): void
    {
        $this->assertEditable($driver);
        $data = $this->validate(HomeCountry::tidy($input, $driver->country_iso3), self::personalRules($driver));

        $this->guardUnique('national_id', fn () => DB::transaction(fn () => $this->writePersonal($driver, $data)));
    }

    /** Where the driver and the truck are from. Asked first: the rows of the file follow from it. */
    public function saveCountry(Driver $driver, string $country): void
    {
        $this->assertEditable($driver);
        $this->validate(['country' => $country], ['country' => [Rule::in(HomeCountry::ALL)]]);
        $driver->update(['country_iso3' => $country]);
    }

    /** @return array<string, list<mixed>> */
    private static function personalRules(Driver $driver): array
    {
        $saved = $driver->privateDetails;
        $kept = fn (string $field): string => filled($saved?->getAttribute($field)) ? 'nullable' : 'required';

        return [
            'full_name' => ['required', 'string', 'min:6', 'max:190'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:-18 years', 'after:1930-01-01'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'governorate' => [$driver->country_iso3 === HomeCountry::IRAQ ? 'required' : 'nullable', Rule::enum(Governorate::class)],
            'address' => [$kept('address'), 'nullable', 'string', 'max:300'],
            // A number already saved is shown masked; leaving the field empty keeps it.
            'national_id' => [$kept('national_id'), 'nullable', ...HomeCountry::idRule($driver->country_iso3)['national_id'], self::nationalIdIsNew($driver)],
            'residence_card_no' => ['nullable', 'string', 'max:40'],
            // The licence can come later, as a photo. It never holds up sending or approval.
            'licence_no' => ['nullable', 'string', 'max:40'],
            'licence_class' => ['nullable', 'string', 'max:30'],
            'licence_expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'passport_no' => ['nullable', 'string', 'max:20'],
            'passport_expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function writePersonal(Driver $driver, array $data): void
    {
        $driver->update(Arr::except($data, DriverPrivateDetail::FIELDS));

        // A licence can be read before we know the name.
        if (filled($driver->full_name)) {
            $driver->user->update(['name' => $driver->full_name]);
        }

        $driver->privateDetails()->updateOrCreate([], array_filter(Arr::only($data, DriverPrivateDetail::FIELDS), filled(...)));
    }

    /** @param array<string, mixed> $input */
    public function saveTruck(Driver $driver, array $input): void
    {
        $this->assertEditable($driver);
        $data = $this->validate(HomeCountry::tidy($input, $driver->country_iso3), self::truckRules($driver));

        $this->guardUnique('plate_number', fn () => DB::transaction(fn () => $this->writeTruck($driver, $data)));
    }

    /** @return array<string, list<mixed>> */
    private static function truckRules(Driver $driver): array
    {
        return [
            'ownership' => ['required', Rule::enum(TruckOwnership::class)],
            'organization_id' => ['nullable', 'required_if:ownership,company', Rule::in(array_keys(self::carriers()))],
            'owner_name' => ['nullable', 'required_if:ownership,other', 'string', 'max:160'],
            ...HomeCountry::plateRules($driver->country_iso3),
            'trailer_plate' => ['nullable', 'string', 'max:30'],
            'make' => ['required', 'string', 'max:60'],
            'colour' => ['nullable', 'string', 'max:40'],
            'model_year' => ['nullable', 'integer', 'min:1960', 'max:'.(now()->year + 1)],
            'chassis_no' => ['nullable', 'regex:/^[A-Z0-9]{5,30}$/', Rule::unique('vehicles')->ignore($driver->vehicle_id)],
            'registration_no' => ['required', 'string', 'max:40'],
            'registration_expires_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'insurance_expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'tank_capacity_l' => ['nullable', 'integer', 'min:1000', 'max:80000'],
            'is_heated' => ['nullable', 'boolean'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function writeTruck(Driver $driver, array $data): void
    {
        $company = $data['ownership'] === TruckOwnership::Company->value ? (int) $data['organization_id'] : null;
        $data['organization_id'] = $company;
        $data['owner_name'] = $data['ownership'] === TruckOwnership::Other->value ? $data['owner_name'] : null;

        // A truck shared with another driver is never rewritten from one driver's phone.
        $vehicle = $driver->vehicle && $driver->vehicle->drivers()->count() === 1 ? $driver->vehicle : new Vehicle;
        $vehicle->fill([
            ...$data, 'plate_country_iso3' => $driver->country_iso3, 'body' => HomeCountry::body($driver->country_iso3, $vehicle->body),
            // Columns that are never null: a Syrian plate has only its number.
            'plate_letter' => (string) ($data['plate_letter'] ?? ''), 'plate_region_code' => (string) ($data['plate_region_code'] ?? ''),
        ])->save();
        $driver->update(['vehicle_id' => $vehicle->id, 'organization_id' => $company]);
        $driver->setRelation('vehicle', $vehicle);
    }

    /**
     * What a paper read from a photo still needs, by the same rules as the typed form. Only the
     * rows that are on the paper: the form has no licence, the licence has no name.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string> field => message
     */
    public function paperErrors(Driver $driver, DriverDocument $paper, array $values): array
    {
        return array_map(fn (array $messages): string => $messages[0], $this->validator(HomeCountry::tidy($values, $driver->country_iso3), self::paperRules($driver, $paper))->errors()->toArray());
    }

    /**
     * Writes a paper's values into the file.
     *
     * @param  array<string, mixed>  $values
     */
    public function savePaper(Driver $driver, DriverDocument $paper, array $values): void
    {
        // A licence photographed after the file was sent fills a gap; it never changes what we reviewed.
        DriverLocked::unless($driver->status->isEditable() || self::lacksLicence($driver, $paper));
        $data = $this->validator(HomeCountry::tidy($values, $driver->country_iso3), self::paperRules($driver, $paper))->validate();

        if ($paper === DriverDocument::DrivingLicence) {
            $this->writePersonal($driver, $data);

            return;
        }

        $truck = Arr::only($data, [...array_keys(self::truckRules($driver))]);
        $personal = [...Arr::except($data, [...array_keys($truck), 'phone']), 'form_phone' => $data['phone'] ?? null];
        $truck = [...$truck, ...self::ownership($data['owner_name'] ?? null, $data['full_name'])];

        // Two unique numbers in one save: the field to blame is the one the database names.
        try {
            DB::transaction(function () use ($driver, $personal, $truck): void {
                $this->writePersonal($driver, $personal);
                $this->writeTruck($driver, $truck);
            });
        } catch (UniqueConstraintViolationException $e) {
            $field = str_contains($e->getMessage(), 'national_id_hash') ? 'national_id' : (str_contains($e->getMessage(), 'chassis_no_unique') ? 'chassis_no' : 'plate_number');

            throw ValidationException::withMessages([$field => __('driver.errors.taken')]);
        }
    }

    public static function lacksLicence(Driver $driver, DriverDocument $paper): bool
    {
        return $paper === DriverDocument::DrivingLicence && $driver->status !== DriverStatus::Suspended
            && ! self::hasLicence($driver);
    }

    /** @return array<string, list<mixed>> */
    private static function paperRules(Driver $driver, DriverDocument $paper): array
    {
        $personal = self::personalRules($driver);

        if ($paper === DriverDocument::DrivingLicence) {
            return [
                'licence_no' => ['required', 'string', 'max:40'],
                'licence_class' => $personal['licence_class'],
                'licence_expires_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            ];
        }

        return [
            ...Arr::except($personal, ['licence_no', 'licence_class', 'licence_expires_on', 'passport_no', 'passport_expires_on']),
            ...Arr::except(self::truckRules($driver), ['ownership', 'organization_id', 'trailer_plate', 'insurance_expires_on', 'tank_capacity_l', 'is_heated']),
            // Many trucks belong to someone else: another name here is not a mistake.
            'owner_name' => ['nullable', 'string', 'max:160'],
            ...array_fill_keys(array_diff([...DriverPrivateDetail::FORM_ROWS, 'phone'], ['form_phone']), ['nullable', 'string', 'max:190']),
        ];
    }

    /** @return array{ownership: string, organization_id: int|null, owner_name: string|null} from the owner's name on the paper */
    private static function ownership(?string $owner, string $driver): array
    {
        $carrier = array_find_key(self::carriers(), fn (string $name): bool => PersonName::same($name, (string) $owner));

        return match (true) {
            $carrier !== null => ['ownership' => TruckOwnership::Company->value, 'organization_id' => $carrier, 'owner_name' => null],
            blank($owner) || PersonName::same($owner, $driver) => ['ownership' => TruckOwnership::Driver->value, 'organization_id' => null, 'owner_name' => null],
            default => ['ownership' => TruckOwnership::Other->value, 'organization_id' => null, 'owner_name' => $owner],
        };
    }

    /**
     * Whole families ("carries") come from the bot. The app only knows single products, so without
     * them the driver keeps the families that the app could not show.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveWork(Driver $driver, array $input): void
    {
        DriverLocked::unless($driver->status !== DriverStatus::Suspended);
        $products = Product::query()->published()->pluck('id')->all();
        $input['carries'] ??= collect($driver->carries)->reject(fn (ProductFamily $family): bool => $family->products()->exists())->pluck('value')->all();

        $data = $this->validate($input, [
            'products' => [$products === [] || $input['carries'] !== [] ? 'nullable' : 'required', 'array'],
            'carries' => ['array'],
            'carries.*' => [Rule::enum(ProductFamily::class)],
            'products.*' => ['integer', Rule::in($products)],
            'countries' => ['required', 'array'],
            'countries.*' => ['string', Rule::in(config('sarh.driver_countries'))],
            'body' => ['nullable', Rule::enum(TruckBody::class)],
        ]);

        $driver->update(['carries' => $data['carries'] ?? []]);
        $driver->products()->sync($data['products'] ?? []);
        $driver->syncDestinations($data['countries']);
        $driver->unsetRelation('products');

        // Not on the paper form. Like the rest of the truck, only while the file is open, and never for another driver's truck.
        if (isset($data['body']) && $driver->status->isEditable() && $driver->vehicle?->drivers()->count() === 1) {
            $driver->vehicle->update(['body' => HomeCountry::body($driver->country_iso3, TruckBody::from($data['body']))]);
        }
    }

    /**
     * How the driver wants to receive the pay. The number is encrypted and only its end goes back to
     * the phone. Who drives for a cargo company is paid by that company.
     *
     * @param  array<string, mixed>  $input
     */
    public function savePay(Driver $driver, array $input): void
    {
        DriverLocked::unless(self::choosesPay($driver));
        $method = is_string($input['method'] ?? null) ? PaymentMethod::tryFrom($input['method']) : null;
        // The number we hold stays when the field is empty, but only for the way it was given for.
        $kept = $method !== null && $method === $driver->pay_method && filled($driver->privateDetails?->pay_account);
        $data = $this->validate($input, [
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'account' => $method === PaymentMethod::Cash ? ['exclude'] : [$kept ? 'nullable' : 'required', 'string', ...match ($method) {
                PaymentMethod::Card => ['regex:/^\d{16,19}$/'],
                PaymentMethod::Bank => ['regex:/^[A-Z0-9]{6,34}$/'],
                default => ['min:6', 'max:120'],
            }],
        ], $method?->isNumbered() ? ['account'] : []);

        if ($kept && blank($data['account'] ?? null)) {
            return;
        }

        DB::transaction(function () use ($driver, $method, $data): void {
            $driver->update(['pay_method' => $method, 'pay_changed_at' => now()]);
            $driver->privateDetails()->updateOrCreate([], [DriverPrivateDetail::PAY => $data['account'] ?? null]);
        });
        activity('drivers')->performedOn($driver)->causedBy($driver->user)->event('pay_changed')->withProperties(['method' => $method?->value])->log('pay_changed');
    }

    public static function choosesPay(Driver $driver): bool
    {
        return $driver->status !== DriverStatus::Suspended && $driver->organization_id === null;
    }

    /**
     * One photo per document: a new one replaces the old. Cleaned like catalogue photos. After
     * the file is sent, a missing photo can still be added; one we have seen is not replaced.
     *
     * @param  UploadedFile|string|null  $file  an upload, or the path of a photo that came another way (WhatsApp)
     */
    public function saveDocument(Driver $driver, DriverDocument $document, UploadedFile|string|null $file): void
    {
        DriverLocked::unless(self::canAdd($driver, $document));
        $isNew = ! $driver->status->isEditable() && self::isEnding($driver, $document);
        $final = PaperPhoto::clean($file);

        $driver->addMedia($final)
            ->usingName($document->value)
            ->usingFileName($document->value.'.'.pathinfo($final, PATHINFO_EXTENSION))
            ->toMediaCollection($document->value);
        $driver->load('media');

        if ($isNew) {
            DriverPaperRenewed::dispatch($driver, $document);
        }
    }

    public static function canAdd(Driver $driver, DriverDocument $document): bool
    {
        if ($document === DriverDocument::OwnerPermission && ! $driver->drivesForOwner()) {
            return false;
        }

        return $driver->status->isEditable()
            || ($driver->status !== DriverStatus::Suspended && (! $driver->document($document) || self::isEnding($driver, $document)));
    }

    /** The paper we have a photo of has run out, or does so soon: the driver may send the new one. Staff write the new date. */
    public static function isEnding(Driver $driver, DriverDocument $document): bool
    {
        $ends = $driver->expiries()[match ($document) {
            DriverDocument::VehicleRegistration => 'registration',
            DriverDocument::DrivingLicence => 'licence',
            DriverDocument::TruckInsurance => 'insurance',
            DriverDocument::Passport => 'passport',
            default => '',
        }] ?? null;
        $photographed = $driver->document($document)?->created_at;

        if (! $ends || ! $photographed) {
            return false;
        }

        // A photo from after our first reminder shows the new paper already, unless that one ended too.
        return collect([$ends->copy()->subDays(RemindOfPapers::FIRST), $ends->copy()->endOfDay()])
            ->contains(fn (Carbon $from): bool => $from->isPast() && $photographed->lt($from));
    }

    public function submit(Driver $driver): void
    {
        $this->assertEditable($driver);

        if (self::blocking($driver) !== []) {
            throw ValidationException::withMessages(['form' => __('driver.errors.incomplete')]);
        }

        $driver->update([
            'status' => DriverStatus::Submitted,
            'rejection_reason' => null,
            'submitted_at' => now(),
        ]);

        DriverSubmitted::dispatch($driver);
    }

    public function setAvailability(Driver $driver, bool $available): void
    {
        DriverLocked::unless($driver->status === DriverStatus::Approved);
        $driver->update(['is_available' => $available]);
    }

    /**
     * For the reviewer: what the file lacks. The licence and the permission of the truck's owner are
     * warnings only: they are not on the paper form, and their photos are optional.
     *
     * @return list<string>
     */
    public static function missing(Driver $driver): array
    {
        $needsPermission = $driver->drivesForOwner() && ! $driver->document(DriverDocument::OwnerPermission);

        return [...self::blocking($driver), ...self::hasLicence($driver) ? [] : ['licence'], ...$needsPermission ? [DriverDocument::OwnerPermission->value] : []];
    }

    /** @return list<string> what the driver must finish before sending: the three steps and the form's photo */
    public static function blocking(Driver $driver): array
    {
        $missing = self::missingDetails($driver);

        foreach (DriverDocument::cases() as $document) {
            if ($document->isRequired() && ! $driver->document($document)) {
                $missing[] = $document->value;
            }
        }

        return $missing;
    }

    public static function hasLicence(Driver $driver): bool
    {
        return $driver->licence_expires_on !== null && filled($driver->privateDetails?->licence_no);
    }

    /** @return list<string> personal, truck or work: what is left to fill in. Staff cannot approve before */
    public static function missingDetails(Driver $driver): array
    {
        $private = $driver->privateDetails;
        $iraqi = $driver->country_iso3 === HomeCountry::IRAQ;

        return array_keys(array_filter([
            'personal' => blank($driver->full_name) || ! $driver->birth_date || ($iraqi && ! $driver->governorate)
                || blank($private?->national_id) || blank($private->address)
                // The driver said later that they are from Iraq: the number follows another rule.
                || ($iraqi && ! preg_match('/^\d{12}$/', (string) $private->national_id)),
            'truck' => ! $driver->vehicle || $driver->vehicle->plate_country_iso3 !== $driver->country_iso3 || ! $driver->vehicle->registration_expires_on || blank($driver->vehicle->registration_no),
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
        DriverLocked::unless($driver->status->isEditable());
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
     * @param  list<string>  $codes  more fields to read as a code
     * @return array<string, mixed>
     */
    private function validate(array $input, array $rules, array $codes = []): array
    {
        return $this->validator($input, $rules, $codes)->validate();
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, list<mixed>>  $rules
     * @param  list<string>  $codes
     */
    private function validator(array $input, array $rules, array $codes = []): ValidatorContract
    {
        foreach ($input as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $value = in_array($key, [...self::CODES, ...$codes], true) ? mb_strtoupper((string) preg_replace('/[\s\-]+/u', '', Digits::latin($value))) : $value;
                $input[$key] = $value === '' ? null : $value;
            }
        }

        return Validator::make($input, $rules, [
            'required' => __('driver.errors.required'),
            'required_if' => __('driver.errors.required'),
            'unique' => __('driver.errors.taken'),
            'max' => __('driver.errors.long'),
            'in' => __('driver.errors.choose'),
            Enum::class => __('driver.errors.choose'),
            'national_id.regex' => __('driver.errors.national_id'),
            'plate_region_code.regex' => __('driver.errors.region_code'),
            'birth_date.before' => __('driver.errors.age'),
            'after' => __('driver.errors.expired'),
            'full_name.min' => __('driver.errors.full_name'),
            'account.regex' => __('driver.errors.'.(($input['method'] ?? null) === PaymentMethod::Card->value ? 'card' : 'bank')),
            'account.min' => __('driver.errors.collector'),
            ...array_fill_keys(['regex', 'string', 'integer', 'min', 'between', 'alpha_num', 'digits_between', 'date_format', 'array', 'boolean', 'numeric', 'tank_capacity_l.max', 'model_year.max'], __('driver.errors.check')),
        ]);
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
