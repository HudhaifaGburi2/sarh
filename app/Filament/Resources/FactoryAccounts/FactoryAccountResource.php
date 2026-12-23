<?php

namespace App\Filament\Resources\FactoryAccounts;

use App\Enums\SiteType;
use App\Filament\Resources\FactoryAccounts\Pages\ListFactoryAccounts;
use App\Filament\Resources\FactoryAccounts\Pages\ViewFactoryAccount;
use App\Filament\Resources\FactoryAccounts\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\FactoryAccounts\RelationManagers\TripsRelationManager;
use App\Filament\Support\FactoryPayActions;
use App\Models\Site;
use App\Shipments\Pay\FactoryAccount;
use App\Support\Money;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** How we stand with every factory: its trucks, and what we paid it. The factory itself is changed under Sites. */
class FactoryAccountResource extends Resource
{
    protected static ?string $model = Site::class;

    protected static ?string $slug = 'factory-accounts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?int $navigationSort = 6;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return __('factory_pay.resources.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('factory_pay.resources.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    /** @return Builder<Site> */
    public static function getEloquentQuery(): Builder
    {
        return Site::query()->withTrashed()->where(fn (Builder $any) => $any
            ->where(fn (Builder $site) => $site->where('type', SiteType::Manufacturer)->whereNull('deleted_at'))
            ->orWhereHas('payments')->orWhereHas('shipments', fn (Builder $trip) => $trip->whereNotNull('factory_due')));
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->paginated([25, 50])
            ->columns([
                TextColumn::make('name')->label(__('factory_pay.fields.site'))->searchable()->sortable()->weight('medium')->description(fn (Site $record): ?string => $record->city),
                ...array_map(fn (string $name): TextColumn => TextColumn::make($name)->label(__("factory_pay.fields.{$name}"))->state(fn (Site $record): string => self::figure($record, $name))
                    ->weight($name === 'left' ? 'bold' : null), ['due', 'paid', 'left']),
                TextColumn::make('open')->label(__('factory_pay.fields.open'))->badge()->color('warning')->placeholder('—')->tooltip(__('factory_pay.hints.open'))
                    ->state(fn (Site $record): ?int => FactoryAccount::of($record)->open ?: null),
            ])
            ->recordUrl(fn (Site $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([FactoryPayActions::pay()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->columnSpanFull()->schema([
                ...array_map(fn (string $name): TextEntry => TextEntry::make($name)->label(__("factory_pay.fields.{$name}"))->state(fn (Site $record): string => self::figure($record, $name))
                    ->size('lg')->weight('bold')->extraAttributes(['data-figure' => $name]), ['due', 'paid', 'left']),
                TextEntry::make('open')->label(__('factory_pay.fields.open'))->state(fn (Site $record): int => FactoryAccount::of($record)->open)->helperText(__('factory_pay.hints.open')),
            ]),
        ]);
    }

    private static function figure(Site $site, string $name): string
    {
        $account = FactoryAccount::of($site);

        return match ($name) {
            'due' => Money::text($account->due, 'USD'),
            'paid' => Money::text($account->paid, 'USD'),
            default => FactoryPayActions::left($account),
        };
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class, TripsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListFactoryAccounts::route('/'), 'view' => ViewFactoryAccount::route('/{record}')];
    }
}
