<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\Attempt;
use App\Filament\Support\DriverSheetActions;
use App\Models\Order;
use App\Models\Shipment;
use App\Orders\RunOrder;
use App\Shipments\TripRules;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        $isOpen = fn (Order $record): bool => $record->status->isOpen();

        return [
            Action::make('announce')->label(__('loads.actions.announce'))->icon(Heroicon::OutlinedMegaphone)->color('success')
                ->visible(fn (Order $record): bool => LoadResource::canCreate() && $isOpen($record) && ! $record->hasArrived())
                ->url(fn (Order $record): string => LoadResource::getUrl('create', ['order' => $record->id])),
            DriverSheetActions::forTrips(),
            $this->button('confirm', Heroicon::OutlinedCheck, 'success')
                ->visible(fn (Order $record): bool => $record->status === OrderStatus::Requested)->requiresConfirmation()->modalDescription(__('loads.order_actions.confirm_hint'))
                ->action(fn (Order $record, RunOrder $run) => $this->change(fn () => $run->confirm($record, ViewLoad::by()))),
            $this->button('complete', Heroicon::OutlinedCheckBadge)->color(fn (Order $record): string => $record->hasArrived() ? 'success' : 'gray')
                ->visible(fn (Order $record): bool => $record->status === OrderStatus::InProgress)->requiresConfirmation()->modalDescription(__('loads.order_actions.complete_hint'))
                ->action(fn (Order $record, RunOrder $run) => $this->change(fn () => $run->complete($record, ViewLoad::by()))),
            $this->button('reopen', Heroicon::OutlinedLockOpen)
                ->visible(fn (Order $record): bool => in_array($record->status, [OrderStatus::Completed, OrderStatus::Cancelled], true))->requiresConfirmation()->modalDescription(__('loads.order_actions.reopen_hint'))
                ->action(fn (Order $record, RunOrder $run) => $this->change(fn () => $run->reopen($record, ViewLoad::by()))),
            ActionGroup::make([
                EditAction::make(),
                $this->button('cancel', Heroicon::OutlinedXCircle, 'danger')
                    ->visible(fn (Order $record): bool => $isOpen($record) || $record->status === OrderStatus::Requested)->modalWidth('md')
                    ->modalSubmitActionLabel(__('loads.order_actions.cancel'))->modalDescription(function (Order $record): string {
                        $trips = $record->shipments()->with(['loadingSite', 'papers', 'certificate'])->whereIn('status', [ShipmentStatus::Planned, ...ShipmentStatus::live()])->get();
                        [$loaded, $waiting] = $trips->partition(fn (Shipment $trip): bool => TripRules::isLoaded($trip));

                        return __('loads.order_actions.cancel_hint', ['waiting' => $waiting->count(), 'loaded' => $loaded->count()]);
                    })
                    ->schema([Textarea::make('reason')->label(__('loads.fields.reason'))->helperText(__('loads.order_actions.reason_hint'))->required()->maxLength(500)->rows(3)])
                    ->action(fn (Order $record, array $data, RunOrder $run) => $this->change(fn () => $run->cancel($record, ViewLoad::by(), $data['reason']))),
            ]),
        ];
    }

    private function button(string $name, Heroicon $icon, string $color = 'gray'): Action
    {
        return Action::make($name)->label(__("loads.order_actions.{$name}"))->icon($icon)->color($color)->authorize('update');
    }

    /** @param Closure(): mixed $do */
    private function change(Closure $do): void
    {
        Attempt::run($do);
        $this->getRecord()->refresh();
    }
}
