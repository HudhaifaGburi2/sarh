<?php

namespace App\Filament\Resources\Organizations;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Filament\Resources\Organizations\Pages\ManageOrganizations;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Filament\Resources\Organizations\RelationManagers\PeopleRelationManager;
use App\Filament\Support\PhoneInput;
use App\Models\Organization;
use App\Support\Countries;
use App\Support\Phone;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Merchants, manufacturers, cargo companies and customs brokers. */
class OrganizationResource extends Resource
{
    protected static ?string $model = Organization::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 20;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('logistics.resources.organization.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('logistics.resources.organization.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('logistics.fields.name'))->required()->maxLength(190)->columnSpanFull(),
            Select::make('type')->label(__('logistics.fields.type'))->options(OrganizationType::class)->required()->native(false)->live(),
            Select::make('status')->label(__('logistics.fields.status'))->options(OrganizationStatus::class)->required()->native(false)
                ->default(OrganizationStatus::Approved),
            Select::make('country_iso3')->label(__('logistics.fields.country'))->options(fn (): array => Countries::all())->searchable()->required()->default('IRQ'),
            TextInput::make('registration_no')->label(__('logistics.fields.registration_number'))->maxLength(60)->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('licence_no')->label(__('customs.fields.licence_no'))->maxLength(60)->extraInputAttributes(['dir' => 'ltr'])
                ->visible(fn (Get $get): bool => in_array($get('type'), [OrganizationType::Broker, OrganizationType::Broker->value], true)),
            TextInput::make('contact_name')->label(__('logistics.fields.contact_name'))->maxLength(120),
            PhoneInput::make('contact_phone_e164')->label(__('logistics.fields.contact_phone')),
            Textarea::make('notes')->label(__('logistics.fields.notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextEntry::make('type')->label(__('logistics.fields.type'))->badge()->color('gray'),
                TextEntry::make('status')->label(__('logistics.fields.status'))->badge(),
                TextEntry::make('country_iso3')->label(__('logistics.fields.country'))->formatStateUsing(fn (string $state): string => Countries::name($state)),
                TextEntry::make('contact_name')->label(__('logistics.fields.contact_name'))->placeholder('—'),
                TextEntry::make('contact_phone_e164')->label(__('logistics.fields.contact_phone'))->extraAttributes(['dir' => 'ltr'])->placeholder('—'),
                TextEntry::make('registration_no')->label(__('logistics.fields.registration_number'))->extraAttributes(['dir' => 'ltr'])->placeholder('—'),
                TextEntry::make('licence_no')->label(__('customs.fields.licence_no'))->placeholder('—')->visible(fn (Organization $record): bool => $record->type === OrganizationType::Broker),
                TextEntry::make('notes')->label(__('logistics.fields.notes'))->columnSpanFull()->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            // A deleted company has no page until it is restored.
            ->recordUrl(fn (Organization $record): ?string => $record->trashed() ? null : self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')->label(__('logistics.fields.name'))->searchable()->sortable()->weight('medium'),
                TextColumn::make('type')->label(__('logistics.fields.type'))->badge()->color('gray'),
                TextColumn::make('status')->label(__('logistics.fields.status'))->badge(),
                TextColumn::make('country_iso3')->label(__('logistics.fields.country'))->formatStateUsing(fn (string $state): string => Countries::name($state)),
                TextColumn::make('contact_phone_e164')->label(__('logistics.fields.contact_phone'))->copyable()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('contact_phone_e164', 'like', Phone::pattern($search)))
                    ->extraAttributes(['dir' => 'ltr'])->placeholder('—'),
                TextColumn::make('drivers_count')->label(__('logistics.fields.drivers_count'))->counts('drivers')->alignEnd(),
                TextColumn::make('users_count')->label(__('partners.people.count'))->counts('users')->alignEnd(),
                TextColumn::make('quote_requests_count')->label(__('logistics.fields.requests_count'))->counts('quoteRequests')->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('logistics.fields.type'))->options(OrganizationType::class),
                SelectFilter::make('status')->label(__('logistics.fields.status'))->options(OrganizationStatus::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOrganizations::route('/'), 'view' => ViewOrganization::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [PeopleRelationManager::class];
    }
}
