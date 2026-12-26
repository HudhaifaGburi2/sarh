<?php

namespace App\Filament\Resources\Drivers\Schemas;

use App\Drivers\HomeCountry;
use App\Enums\Governorate;
use App\Enums\OrganizationType;
use App\Enums\PaymentMethod;
use App\Enums\ProductFamily;
use App\Enums\TruckBody;
use App\Enums\TruckOwnership;
use App\Filament\Support\LogisticsFields;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Models\Vehicle;
use App\Support\Countries;
use App\Support\Digits;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * The driver's file as staff fill it in. Unlike the app, nothing but the name is required:
 * papers arrive in pieces, and approval checks that the file is complete.
 */
final class DriverForm
{
    public static function configure(Schema $schema): Schema
    {
        $text = fn (string $name, int $max, ?string $label = null): TextInput => TextInput::make($name)->label(__('logistics.fields.'.($label ?? $name)))->maxLength($max);
        $code = fn (string $name, int $max): TextInput => $text($name, $max)->extraInputAttributes(['dir' => 'ltr'])->autocomplete(false)
            ->mutateStateForValidationUsing(self::latin(...))->dehydrateStateUsing(self::latin(...));
        $date = fn (string $name): DatePicker => DatePicker::make($name)->label(__("logistics.fields.{$name}"));

        return $schema->columns(1)->components([
            Section::make(__('logistics.sections.driver'))->columns(2)->schema([
                $text('full_name', 190)->required(),
                Select::make('organization_id')->label(__('logistics.fields.carrier'))->placeholder(__('logistics.fields.independent'))
                    ->relationship('organization', 'name', fn (Builder $query) => $query->where('type', OrganizationType::Carrier))->searchable()->preload()
                    ->required(fn (Get $get): bool => self::isCompanyTruck($get('vehicle.ownership'))),
                $date('birth_date')->before('-18 years')->validationMessages(['before' => __('driver.errors.age')]),
                $text('birth_place', 120),
                Select::make('country_iso3')->label(__('logistics.fields.home_country'))->options(fn (): array => array_combine(HomeCountry::ALL, array_map(Countries::name(...), HomeCountry::ALL)))
                    ->default(HomeCountry::IRAQ)->required()->selectablePlaceholder(false)->live()->native(false),
                Select::make('governorate')->label(__('logistics.fields.governorate'))->options(Governorate::class)->searchable()->visible(fn (Get $get): bool => $get('country_iso3') === HomeCountry::IRAQ),
                $text('licence_class', 30),
                $date('licence_expires_on'),
                $date('passport_expires_on'),
                Select::make('pay_method')->label(__('logistics.fields.pay_method'))->options(PaymentMethod::class),
            ]),

            Section::make(__('logistics.sections.private'))->description(__('logistics.sections.private_hint'))
                ->visible(fn (): bool => auth()->user()?->can('drivers.private') ?? false)
                ->statePath('private')->columns(2)->schema(array_map(fn (string $field): TextInput => match ($field) {
                    'national_id' => $code($field, 20)->rules(fn (Get $get): array => HomeCountry::idRule((string) $get('../country_iso3'))['national_id'])->validationMessages(['regex' => __('logistics.errors.national_id')])
                        ->rule(fn (?Driver $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            if (filled($value) && DriverPrivateDetail::isTaken((string) $value, $record?->id)) {
                                $fail(__('logistics.errors.national_id_used'));
                            }
                        }),
                    'address', 'residence_address' => $text($field, 300),
                    DriverPrivateDetail::PAY => $text($field, 120),
                    'neighbourhood', 'national_id_issuer', 'residence_card_issuer', 'mother_name', 'wife_name' => $text($field, 190),
                    default => $code($field, 40),
                }, DriverPrivateDetail::FIELDS)),

            // Saved only when there is a plate: a truck without one cannot be found again.
            Section::make(__('logistics.sections.truck'))->columns(3)
                ->relationship('vehicle', fn (?array $state): bool => filled($state['plate_number'] ?? null))
                ->mutateRelationshipDataBeforeCreateUsing(self::fromDriversCountry(...))->mutateRelationshipDataBeforeSaveUsing(self::fromDriversCountry(...))
                ->schema([
                    $code('plate_number', 9)->regex(fn (Get $get): string => $get('../country_iso3') === HomeCountry::IRAQ ? '/^\d{1,7}$/' : '/^\d{3,9}$/')
                        ->required(fn (?Vehicle $record, Get $get): bool => $record !== null || filled($get('make')) || filled($get('registration_no')))
                        ->validationMessages(['required' => __('logistics.errors.plate_with_truck')])
                        ->rule(fn (?Vehicle $record, Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $get): void {
                            $used = Vehicle::query()->where([
                                'plate_country_iso3' => $get('../country_iso3'),
                                'plate_number' => (string) $value,
                                'plate_letter' => mb_strtoupper((string) $get('plate_letter')),
                                'plate_region_code' => (string) self::latin($get('plate_region_code')),
                            ])->when($record, fn (Builder $query) => $query->whereKeyNot($record?->id))->exists();

                            if ($used) {
                                $fail(__('logistics.errors.plate_used'));
                            }
                        }),
                    $code('plate_letter', 3)->dehydrateStateUsing(fn (?string $state): string => mb_strtoupper((string) $state)),
                    $code('plate_region_code', 4)->regex(fn (Get $get): string => $get('../country_iso3') === HomeCountry::IRAQ ? '/^(1[1-9]|2\d)$/' : '/^\d{1,4}$/')->dehydrateStateUsing(fn (?string $state): string => (string) self::latin($state)),
                    Select::make('body')->label(__('logistics.fields.body'))->options(TruckBody::class)->default(TruckBody::Tank)
                        ->required()->selectablePlaceholder(false)->native(false)->visible(fn (Get $get): bool => $get('../country_iso3') === HomeCountry::IRAQ),
                    Select::make('ownership')->label(__('logistics.fields.ownership'))->options(TruckOwnership::class)->default(TruckOwnership::Driver)
                        ->required()->selectablePlaceholder(false)->live()->native(false),
                    $text('owner_name', 160),
                    $text('trailer_plate', 30),
                    $text('make', 60),
                    $text('colour', 40),
                    TextInput::make('model_year')->label(__('logistics.fields.model_year'))->integer()->minValue(1960)->maxValue((int) now()->year + 1),
                    $code('chassis_no', 30)->unique('vehicles', 'chassis_no', ignorable: fn (?Vehicle $record): ?Vehicle => $record)
                        ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? mb_strtoupper((string) self::latin($state)) : null),
                    $code('registration_no', 40),
                    $date('registration_expires_on'),
                    $date('insurance_expires_on'),
                    TextInput::make('tank_capacity_l')->label(__('logistics.fields.tank_capacity'))->integer()->minValue(1000)->maxValue(80000),
                    Select::make('is_heated')->label(__('logistics.fields.is_heated'))->boolean(__('driver.yes'), __('driver.no'))->native(false),
                ]),

            Section::make(__('logistics.sections.work'))->columns(2)->schema([
                Select::make('carries')->label(__('logistics.fields.carries'))->multiple()->options(ProductFamily::class)->helperText(__('logistics.hints.carries')),
                LogisticsFields::products(),
                Select::make('countries')->label(__('logistics.fields.countries'))->multiple()
                    ->options(fn (): array => collect((array) config('sarh.driver_countries'))->mapWithKeys(fn (string $code): array => [$code => Countries::name($code)])->all()),
            ]),
        ]);
    }

    /** Numbers are also typed on an Arabic keyboard. */
    private static function latin(mixed $state): ?string
    {
        return $state === null ? null : Digits::latin(trim((string) $state));
    }

    /**
     * The plate is of the driver's country, and a Syrian truck is a flatbed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function fromDriversCountry(array $data, Get $get): array
    {
        $country = (string) $get('country_iso3');
        $body = $data['body'] ?? null;

        return [...$data, 'plate_country_iso3' => $country, 'body' => HomeCountry::body($country, $body instanceof TruckBody ? $body : TruckBody::tryFrom((string) $body))];
    }

    private static function isCompanyTruck(mixed $ownership): bool
    {
        return ($ownership instanceof TruckOwnership ? $ownership->value : $ownership) === TruckOwnership::Company->value;
    }
}
