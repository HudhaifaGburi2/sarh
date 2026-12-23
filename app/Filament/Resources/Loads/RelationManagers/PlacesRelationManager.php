<?php

namespace App\Filament\Resources\Loads\RelationManagers;

use App\Enums\PlaceStatus;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\Attempt;
use App\Loads\LeaveLoad;
use App\Models\LoadPlace;
use App\Shipments\TripRules;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/** The drivers on a load, live: who took a place, who waits and since when, and who left. */
class PlacesRelationManager extends RelationManager
{
    protected static string $relationship = 'places';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('loads.sections.places');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    #[On('load-changed')]
    public function reload(): void
    {
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['driver.vehicle', 'shipment.loadingSite', 'shipment.papers', 'shipment.certificate'])
                ->orderByRaw("FIELD(status, 'taken', 'offered', 'waiting') = 0")->orderByRaw("FIELD(status, 'taken', 'offered', 'waiting')")->orderBy('id'))
            ->poll('30s')->paginated([25, 50])
            ->emptyStateHeading(__('loads.places_empty'))
            ->columns([
                TextColumn::make('driver.full_name')->label(__('loads.fields.driver'))->weight('medium')
                    ->url(fn (LoadPlace $record): string => DriverResource::getUrl('view', ['record' => $record->driver_id]))
                    ->description(fn (LoadPlace $record): string => (string) $record->driver->vehicle?->plate()),
                TextColumn::make('status')->label(__('loads.fields.status'))->badge()
                    ->description(fn (LoadPlace $record): ?string => $record->reason),
                TextColumn::make('shipment.tracking_no')->label(__('loads.fields.trip'))->placeholder('—')->fontFamily('mono')
                    ->url(fn (LoadPlace $record): ?string => $record->shipment ? ShipmentResource::getUrl('view', ['record' => $record->shipment]) : null)
                    ->description(fn (LoadPlace $record): ?string => $record->shipment?->status->getLabel()),
                TextColumn::make('created_at')->label(__('loads.fields.since'))->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz),
                TextColumn::make('offer_expires_at')->label(__('loads.fields.offer_until'))->dateTime('Y-m-d H:i', $tz)->placeholder('—'),
                IconColumn::make('is_late')->label(__('loads.fields.late'))->boolean()->trueColor('danger')->falseIcon(''),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('remove')->label(__('loads.actions.remove'))->icon(Heroicon::OutlinedXMark)->color('danger')
                        ->authorize('update')->visible(fn (LoadPlace $record): bool => $record->status->isLive())->modalWidth('md')
                        ->schema([Textarea::make('reason')->label(__('loads.fields.reason'))->required()->maxLength(500)->rows(3)])
                        ->action(fn (LoadPlace $record, array $data, LeaveLoad $leave) => $this->change(fn () => $leave($record, ViewLoad::by(), $data['reason']))),
                    Action::make('no_show')->label(__('loads.actions.no_show'))->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->authorize('update')->visible(fn (LoadPlace $record): bool => $record->status === PlaceStatus::Taken && $record->shipment && ! TripRules::isLoaded($record->shipment))
                        ->requiresConfirmation()->modalDescription(__('loads.actions.no_show_confirm'))
                        ->action(fn (LoadPlace $record, LeaveLoad $leave) => $this->change(fn () => $leave->noShow($record, ViewLoad::by()))),
                    Action::make('excuse')->label(__('loads.actions.excuse'))->icon(Heroicon::OutlinedHandThumbUp)->color('gray')
                        ->authorize('update')->visible(fn (LoadPlace $record): bool => $record->is_late)
                        ->action(fn (LoadPlace $record, LeaveLoad $leave) => $this->change(fn () => $leave->excuse($record, ViewLoad::by()))),
                ]),
            ]);
    }

    /** @param Closure(): mixed $do */
    private function change(Closure $do): void
    {
        Attempt::run($do);
        $this->dispatch('load-changed');
    }
}
