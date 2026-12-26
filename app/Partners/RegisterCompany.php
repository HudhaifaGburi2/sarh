<?php

namespace App\Partners;

use App\Enums\Governorate;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Enums\TruckBody;
use App\Events\CompanyRegistered;
use App\Models\Organization;
use App\Models\Site;
use App\Models\User;
use App\Support\Countries;
use App\Support\Position;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A company registers itself, on the website or, a factory, in the bot (ADR 0031). They signed in before, with the code or
 * with Google, and their phone is the company's contact. The company is pending until staff approve it: what kind it says it is
 * opens nothing (Partners), and no order can name a factory yet. Until then the same person corrects it here.
 */
final class RegisterCompany
{
    /** Iraq, with a little of the border: south, north, west, east. */
    private const IRAQ = [29.0, 37.5, 38.7, 48.8];

    /**
     * @param  array<string, mixed>  $input  the keys of rules()
     *
     * @throws ValidationException
     */
    public function __invoke(User $user, OrganizationType $type, array $input, Source $source): Organization
    {
        $data = self::check($type, $input)->validate();

        return DB::transaction(function () use ($user, $type, $data, $source): Organization {
            // Two taps on "Send" are one company.
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $user->isClient() || $user->contactPhone() === null || ($user->phone_e164 !== null && $user->phone_verified_at === null)) {
                throw ValidationException::withMessages(['name' => __('account.errors.not_allowed')]);
            }

            $company = self::of($user, $type);

            // Staff approved it meanwhile: from now on they change it.
            if ($company && $company->status !== OrganizationStatus::Pending) {
                return $company;
            }

            $isNew = $company === null;
            $company ??= new Organization(['type' => $type, 'status' => OrganizationStatus::Pending]);
            $company->fill([
                'name' => $data['name'], 'country_iso3' => $data['country'] ?? 'IRQ', 'contact_name' => $data['person'], 'contact_phone_e164' => $user->contactPhone(),
                'contact_unproven' => $user->phone_e164 === null,
                'fleet_size' => $data['fleet_size'] ?? null, 'licence_no' => ($data['licence_no'] ?? null) ?: null,
            ])->save();

            if ($type === OrganizationType::Manufacturer) {
                $this->site($company, $data);
            }

            if ($isNew) {
                $company->users()->attach($user, ['role' => 'manager']);
                activity('partners')->performedOn($company)->causedBy($user)->withProperties(['source' => $source->value])->event('registered')->log('registered');
                DB::afterCommit(fn () => CompanyRegistered::dispatch($company));
            }

            // The account began with the phone alone.
            if ($user->name === $user->phone_e164) {
                $user->update(['name' => $data['person']]);
            }

            return $company;
        });
    }

    /** @param  array<string, mixed>  $input */
    public static function check(OrganizationType $type, array $input): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make($input, self::rules($type), self::messages());
    }

    /** The company of this kind that this person registered or works for: the one still being checked first. */
    public static function of(User $user, OrganizationType $type): ?Organization
    {
        return $user->organizations()->where('type', $type)->orderByRaw('status = ? DESC', [OrganizationStatus::Pending->value])->latest('organizations.id')->first();
    }

    public static function isInIraq(Position $place): bool
    {
        [$south, $north, $west, $east] = self::IRAQ;

        return $place->latitude >= $south && $place->latitude <= $north && $place->longitude >= $west && $place->longitude <= $east;
    }

    /**
     * Where the factory loads. What it supplies makes it a choice for the orders of that product; its place is the map
     * link that drivers get.
     *
     * @param  array<string, mixed>  $data
     */
    private function site(Organization $company, array $data): void
    {
        $governorate = Governorate::from($data['governorate']);
        $site = $company->sites()->oldest('id')->first() ?? new Site(['organization_id' => $company->id, 'type' => SiteType::Manufacturer, 'country_iso3' => 'IRQ']);
        $site->fill([
            'name' => $data['name'],
            'governorate' => $governorate,
            // Drivers read the town in Arabic wherever a load is shown.
            'city' => ($data['city'] ?? null) ?: __("logistics.governorates.{$governorate->value}", [], 'ar'),
            'latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null,
            'contact_name' => $company->contact_name, 'contact_phone_e164' => $company->contact_phone_e164,
            'other_products' => ($data['other'] ?? null) ?: null,
            'trucks_per_day' => $data['trucks_per_day'] ?? null,
            'truck_bodies' => array_values($data['bodies'] ?? []) ?: null,
            'loading_hours' => ($data['hours'] ?? null) ?: null,
        ])->save();
        $site->products()->sync(Supplies::products($data['supplies'] ?? []));
    }

    /** @return array<string, list<mixed>> */
    public static function rules(OrganizationType $type): array
    {
        [$south, $north, $west, $east] = self::IRAQ;

        return [
            'name' => ['required', 'string', 'max:160'],
            'person' => ['required', 'string', 'max:120'],
            ...$type === OrganizationType::Manufacturer ? [
                'supplies' => ['required_without:other', 'array'],
                'supplies.*' => [Rule::in(Supplies::options()->keys()->all())],
                'other' => ['nullable', 'string', 'max:300'],
                'governorate' => ['required', Rule::in(array_column(Governorate::cases(), 'value'))],
                'city' => ['nullable', 'string', 'max:80'],
                'latitude' => ['nullable', 'numeric', "between:{$south},{$north}", 'required_with:longitude'],
                'longitude' => ['nullable', 'numeric', "between:{$west},{$east}", 'required_with:latitude'],
                'trucks_per_day' => ['nullable', 'integer', 'between:1,2000'],
                'bodies' => ['nullable', 'array'],
                'bodies.*' => [Rule::in(array_column(TruckBody::cases(), 'value'))],
                'hours' => ['nullable', 'string', 'max:120'],
            ] : ['country' => ['required', Rule::in(array_keys(Countries::all()))]],
            ...$type === OrganizationType::Carrier ? ['fleet_size' => ['nullable', 'integer', 'between:1,5000']] : [],
            ...$type === OrganizationType::Broker ? ['licence_no' => ['nullable', 'string', 'max:60']] : [],
        ];
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return [
            'required' => __('quote.errors.required'), 'max' => __('quote.errors.max'), 'in' => __('quote.errors.choose'),
            'supplies.required_without' => __('register.errors.supplies'), 'supplies.*.in' => __('register.errors.supplies'),
            ...array_fill_keys(['latitude.between', 'latitude.required_with', 'longitude.between', 'longitude.required_with'], __('register.errors.outside')),
            ...array_fill_keys(['trucks_per_day.integer', 'trucks_per_day.between', 'fleet_size.integer', 'fleet_size.between'], __('register.errors.trucks')),
        ];
    }
}
