<?php

namespace App\Filament\Resources\CustomsClearances;

use App\Customs\Declaration;
use App\Customs\Pack;
use App\Enums\ClearanceStatus;
use App\Enums\OrganizationType;
use App\Filament\Resources\CustomsClearances\Pages\ListCustomsClearances;
use App\Filament\Resources\CustomsClearances\Pages\ViewCustomsClearance;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\CustomsActions;
use App\Models\CustomsClearance;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The customs files of trucks that leave the country (ADR 0018): papers, status, fee and what it saves. */
class CustomsClearanceResource extends Resource
{
    protected static ?string $model = CustomsClearance::class;

    protected static ?string $slug = 'customs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?int $navigationSort = 7;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('customs.resources.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customs.resources.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    /** What waits for an answer. */
    public static function getNavigationBadge(): ?string
    {
        return (string) (CustomsClearance::query()->whereIn('status', [ClearanceStatus::Query, ClearanceStatus::Rejected])->count() ?: '') ?: null;
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');
        $money = fn (?string $state): ?string => $state === null ? null : self::usd($state);

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['border', 'broker', ...Pack::RELATIONS]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('shipment.tracking_no')->label(__('customs.fields.shipment'))->searchable()->fontFamily('mono')->weight('medium')
                    ->description(fn (CustomsClearance $record): ?string => $record->shipment->plate),
                TextColumn::make('border.name')->label(__('customs.fields.border'))->description(fn (CustomsClearance $record): string => $record->direction->getLabel()),
                TextColumn::make('broker.name')->label(__('customs.fields.broker'))->placeholder(__('customs.fields.ourselves')),
                TextColumn::make('trip')->label(__('customs.fields.trip'))->badge()->state(fn (CustomsClearance $record) => $record->shipment->status),
                TextColumn::make('pack')->label(__('customs.fields.papers'))->state(fn (CustomsClearance $record): string => (new Pack($record))->count())->extraAttributes(['dir' => 'ltr'])
                    ->color(fn (CustomsClearance $record): string => (new Pack($record))->missing()->isEmpty() ? 'success' : 'warning'),
                TextColumn::make('status')->label(__('customs.fields.status'))->badge()->description(fn (CustomsClearance $record): ?string => $record->remark),
                TextColumn::make('declaration_no')->label(__('customs.fields.declaration_no'))->searchable()->placeholder('—')->toggleable(),
                TextColumn::make('fee_usd')->label(__('customs.fields.fee_usd'))->formatStateUsing($money)->placeholder('—')->toggleable()
                    ->description(fn (CustomsClearance $record): ?string => $record->savedUsd() === null ? null : __('customs.fields.saving').' '.$money($record->savedUsd())),
                TextColumn::make('cleared_at')->label(__('customs.fields.cleared_at'))->dateTime('Y-m-d H:i', $tz)->sortable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('border_site_id')->label(__('customs.fields.border'))->relationship('border', 'name')->preload(),
                SelectFilter::make('broker_id')->label(__('customs.fields.broker'))->relationship('broker', 'name', fn (Builder $query) => $query->where('type', OrganizationType::Broker))->preload(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');
        $entry = fn (string $name): TextEntry => TextEntry::make($name)->label(__("customs.fields.{$name}"))->placeholder('—');
        $money = fn (string $state): string => self::usd($state);

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
                Group::make([
                    Section::make(__('customs.fields.papers'))->key('papers-section')->headerActions(CustomsActions::papers())->schema([
                        ViewEntry::make('papers')->hiddenLabel()->view('filament.customs.papers'),
                    ]),
                    Section::make(__('customs.sections.declare'))->description(__('customs.hints.declare'))->schema([
                        ViewEntry::make('declaration')->hiddenLabel()->view('filament.customs.declaration'),
                    ]),
                ])->columnSpan(['lg' => 2]),
                Group::make([
                    Section::make(__('customs.sections.status'))->schema([
                        $entry('status')->badge(),
                        $entry('remark')->visible(fn (CustomsClearance $record): bool => filled($record->remark))->weight('medium'),
                        $entry('shipment')->state(fn (CustomsClearance $record): string => $record->shipment->tracking_no.' · '.$record->shipment->status->getLabel())
                            ->url(fn (CustomsClearance $record): string => ShipmentResource::getUrl('view', ['record' => $record->shipment])),
                        $entry('border')->state(fn (CustomsClearance $record): string => $record->border->name.' · '.$record->direction->getLabel()),
                        $entry('broker')->state(fn (CustomsClearance $record): string => $record->broker->name ?? __('customs.fields.ourselves')),
                        $entry('declaration_no')->copyable(),
                        $entry('submitted_at')->dateTime('Y-m-d H:i', $tz),
                        $entry('cleared_at')->dateTime('Y-m-d H:i', $tz),
                    ]),
                    Section::make(__('customs.sections.cost'))->schema([
                        $entry('fee_usd')->formatStateUsing($money),
                        $entry('usual_usd')->formatStateUsing($money)->helperText(fn (CustomsClearance $record): ?string => $record->usual_usd === null ? __('customs.hints.no_usual') : null),
                        $entry('saving')->state(fn (CustomsClearance $record): ?string => $record->savedUsd() === null ? null : $money($record->savedUsd()))->weight('bold'),
                    ]),
                ])->columnSpan(['lg' => 1]),
            ]),
        ]);
    }

    /** A truck can cost more than before. The mark keeps the minus in front of the number in Arabic text. */
    public static function usd(string $amount): string
    {
        return ($amount[0] === '-' ? "\u{200E}" : '').Money::text($amount, 'USD');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListCustomsClearances::route('/'), 'view' => ViewCustomsClearance::route('/{record}')];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return [...Declaration::RELATIONS, ...Pack::RELATIONS];
    }
}
