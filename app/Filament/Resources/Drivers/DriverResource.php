<?php

namespace App\Filament\Resources\Drivers;

use App\Drivers\DriverProfile;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\ProductFamily;
use App\Enums\ReadingStatus;
use App\Filament\Resources\Drivers\Actions\FormReadingActions;
use App\Filament\Resources\Drivers\Pages\EditDriver;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Drivers\Pages\ViewDriver;
use App\Filament\Resources\Drivers\RelationManagers\PointsRelationManager;
use App\Filament\Resources\Drivers\Schemas\DriverForm;
use App\Filament\Resources\Shipments\RelationManagers\ShipmentsRelationManager;
use App\Filament\Support\DriverSheetActions;
use App\Models\Driver;
use App\Models\DriverReading;
use App\Models\Product;
use App\Support\Countries;
use App\Support\Locales;
use App\Support\Phone;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Drivers and their trucks: who is waiting for approval, whose papers run out soon, and the
 * driver's file with our decision on it. ID numbers are on the view page behind an action.
 */
class DriverResource extends Resource
{
    protected static ?string $model = Driver::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 10;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('logistics.resources.driver.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('logistics.resources.driver.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    /** There is no title column: a driver who has just signed up has a phone and no name. */
    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof Driver ? ($record->full_name ?? (string) $record->user->phone_e164) : '';
    }

    /** Drivers waiting for approval. */
    public static function getNavigationBadge(): ?string
    {
        $count = static::canViewAny() ? Driver::query()->where('status', DriverStatus::Submitted)->count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return DriverStatus::Submitted->getLabel();
    }

    public static function form(Schema $schema): Schema
    {
        return DriverForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'vehicle', 'organization']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('full_name')->label(__('logistics.fields.full_name'))->searchable()->sortable()->weight('medium')->placeholder('—'),
                TextColumn::make('user.phone_e164')->label(__('logistics.fields.phone'))->copyable()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('user', fn (Builder $user) => $user->where('phone_e164', 'like', Phone::pattern($search))))
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('status')->label(__('logistics.fields.status'))->badge()->sortable()->description(fn (Driver $record): ?string => $record->via_trader ? __('permits.via_trader.label') : null),
                TextColumn::make('vehicle.plate_number')->label(__('logistics.fields.plate'))->searchable()->placeholder('—')
                    ->formatStateUsing(fn (Driver $record): string => (string) $record->vehicle?->plate())->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('organization.name')->label(__('logistics.fields.carrier'))->searchable()->placeholder(__('logistics.fields.independent')),
                IconColumn::make('is_available')->label(__('logistics.fields.available'))->boolean(),
                TextColumn::make('next_expiry')->label(__('logistics.fields.next_expiry'))->placeholder('—')
                    ->state(fn (Driver $record): ?string => ($record->nextExpiry()[1] ?? null)?->format('Y-m-d'))
                    ->description(fn (Driver $record): ?string => ($expiry = $record->nextExpiry()) ? __("logistics.expiry.{$expiry[0]}") : null)
                    ->color(fn (Driver $record): ?string => ($expiry = $record->nextExpiry()) && $expiry[1]->lt(today()->addDays(30)) ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('logistics.fields.status'))->options(DriverStatus::class)->multiple(),
                SelectFilter::make('organization_id')->label(__('logistics.fields.carrier'))->relationship('organization', 'name')->searchable()->preload(),
                SelectFilter::make('products')->label(__('logistics.fields.products'))->relationship('products', 'slug')->preload()
                    ->getOptionLabelFromRecordUsing(fn (Product $record): string => $record->localized('name')->text),
                SelectFilter::make('carries')->label(__('logistics.fields.carries'))->options(ProductFamily::class)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $its, string $family) => $its->whereJsonContains('carries', $family))),
                Filter::make('expiring')->label(__('logistics.filters.expiring'))->query(function (Builder $query): void {
                    $limit = today()->addDays(30);
                    $query->where(fn (Builder $any) => $any
                        ->where('licence_expires_on', '<', $limit)
                        ->orWhere('passport_expires_on', '<', $limit)
                        ->orWhereHas('vehicle', fn (Builder $vehicle) => $vehicle->where('registration_expires_on', '<', $limit)->orWhere('insurance_expires_on', '<', $limit)));
                }),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->toolbarActions([DriverSheetActions::forDrivers()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');
        $entry = fn (string $name, string $label): TextEntry => TextEntry::make($name)->label(__("logistics.fields.{$label}"))->placeholder('—');
        $date = fn (string $name, string $label): TextEntry => $entry($name, $label)->date('Y-m-d');

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
                Group::make([
                    Section::make(__('logistics.sections.driver'))->columns(2)->schema([
                        $entry('full_name', 'full_name'),
                        $entry('user.phone_e164', 'phone')->copyable()->formatStateUsing(fn (string $state): string => Phone::international($state))->extraAttributes(['dir' => 'ltr']),
                        $date('birth_date', 'birth_date'),
                        $entry('birth_place', 'birth_place'),
                        $entry('country_iso3', 'home_country')->formatStateUsing(fn (string $state): string => Countries::name($state)),
                        $entry('governorate', 'governorate'),
                        $entry('organization.name', 'carrier')->placeholder(__('logistics.fields.independent')),
                        $entry('licence_class', 'licence_class'),
                        $date('licence_expires_on', 'licence_expires_on'),
                        $date('passport_expires_on', 'passport_expires_on'),
                        $entry('pay_method', 'pay_method')->visible(fn (Driver $record): bool => $record->organization_id === null),
                    ]),
                    Section::make(__('logistics.sections.truck'))->columns(2)->schema([
                        $entry('vehicle.plate_number', 'plate')->formatStateUsing(fn (Driver $record): string => (string) $record->vehicle?->plate())->extraAttributes(['dir' => 'ltr']),
                        $entry('vehicle.body', 'body'),
                        $entry('vehicle.trailer_plate', 'trailer_plate'),
                        $entry('vehicle.ownership', 'ownership'),
                        $entry('vehicle.owner_name', 'owner_name'),
                        $entry('vehicle.make', 'make'),
                        $entry('vehicle.colour', 'colour'),
                        $entry('vehicle.model_year', 'model_year'),
                        $entry('vehicle.chassis_no', 'chassis_no'),
                        $entry('vehicle.registration_no', 'registration_no'),
                        $date('vehicle.registration_expires_on', 'registration_expires_on'),
                        $date('vehicle.insurance_expires_on', 'insurance_expires_on'),
                        $entry('vehicle.tank_capacity_l', 'tank_capacity')->numeric(),
                        $entry('vehicle.is_heated', 'is_heated')->formatStateUsing(fn (mixed $state): string => __($state ? 'driver.yes' : 'driver.no')),
                    ]),
                    Section::make(__('logistics.sections.work'))->schema([
                        $entry('products', 'products')->badge()->color('gray')
                            ->state(fn (Driver $record): array => $record->carriedNames()),
                        $entry('works', 'works')->state(fn (Driver $record): ?string => ($where = $record->worksWhere()) ? __("logistics.works.{$where}") : null),
                        $entry('countries', 'countries')
                            ->state(fn (Driver $record): string => implode(Locales::listSeparator(app()->getLocale()), array_map(Countries::name(...), $record->destinations()))),
                        $entry('trips_late', 'trips_late')->color(fn (int $state): string => $state ? 'warning' : 'gray')
                            ->state(fn (Driver $record): int => $record->places()->where('is_late', true)->count()),
                    ]),
                ])->columnSpan(['lg' => 2]),
                Group::make([
                    Section::make(__('logistics.reading.section'))->key('form-reading')->footerActions(FormReadingActions::all())->schema([
                        ViewEntry::make('formReading')->hiddenLabel()->view('filament.drivers.form-reading'),
                    ]),
                    Section::make(__('logistics.sections.review'))->schema([
                        $entry('status', 'status')->badge()->helperText(fn (Driver $record): ?string => $record->via_trader ? __('permits.via_trader.label').'. '.__('permits.via_trader.text') : null),
                        $entry('rejection_reason', 'reason')->visible(fn (Driver $record): bool => filled($record->rejection_reason)),
                        $entry('missing', 'missing')->listWithLineBreaks()->placeholder(__('logistics.fields.complete'))
                            ->state(fn (Driver $record): array => array_map(
                                fn (string $item): string => DriverDocument::tryFrom($item)?->getLabel() ?? __("logistics.steps.{$item}"),
                                DriverProfile::missing($record),
                            )),
                        // Rows the driver changed after the photo was read: the ones to compare with the paper.
                        $entry('corrected', 'corrected')->listWithLineBreaks()->placeholder(__('logistics.fields.corrected_none'))
                            ->visible(fn (Driver $record): bool => $record->readings->contains('status', ReadingStatus::Confirmed))
                            ->state(fn (Driver $record): array => $record->readings->flatMap(fn (DriverReading $reading): array => $reading->corrected ?? [])
                                ->unique()->map(fn (string $row): string => __("logistics.fields.{$row}"))->values()->all()),
                        $entry('submitted_at', 'submitted_at')->dateTime('Y-m-d H:i', $tz),
                        $entry('consent_at', 'consent_at')->dateTime('Y-m-d H:i', $tz)->placeholder(__('logistics.fields.consent_none')),
                        $entry('reviewer.name', 'reviewed_by'),
                    ]),
                    Section::make(__('logistics.sections.documents'))->visible(fn (): bool => auth()->user()?->can('drivers.private') ?? false)
                        ->schema(array_map(
                            fn (DriverDocument $document): TextEntry => TextEntry::make("document_{$document->value}")->hiddenLabel()
                                ->icon(fn (Driver $record): Heroicon => $record->document($document) ? Heroicon::OutlinedPhoto : Heroicon::OutlinedXMark)
                                ->state($document->getLabel())
                                ->color(fn (Driver $record): string => $record->document($document) ? 'primary' : 'gray')
                                ->url(fn (Driver $record): ?string => $record->document($document)
                                    ? route('filament.admin.driver-document', [$record, $document]) : null)
                                ->openUrlInNewTab(),
                            DriverDocument::cases(),
                        )),
                ])->columnSpan(['lg' => 1]),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [ShipmentsRelationManager::class, PointsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDrivers::route('/'),
            'view' => ViewDriver::route('/{record}'),
            'edit' => EditDriver::route('/{record}/edit'),
        ];
    }
}
