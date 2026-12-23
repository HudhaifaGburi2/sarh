<?php

namespace App\Filament\Resources\Shipments\Pages;

use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\Attempt;
use App\Filament\Support\LogisticsFields;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Shipment;
use App\Shipments\CancelShipment;
use App\Shipments\Journal;
use App\Shipments\MoveShipment;
use App\Shipments\SetExpectedArrival;
use App\Shipments\StartShipment;
use App\Shipments\TripRules;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/** @property Shipment $record */
class ViewShipment extends ViewRecord
{
    protected static string $resource = ShipmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->button('assign', Heroicon::OutlinedUserPlus, 'success')
                ->visible(fn (Shipment $record): bool => $record->status === ShipmentStatus::Planned)->modalWidth('md')
                ->schema([LogisticsFields::driver()->required()])
                ->action(fn (Shipment $record, array $data, StartShipment $start) => $this->change(
                    fn () => $start->assign($record, Driver::query()->with('user')->findOrFail($data['driver_id']), ViewLoad::by()),
                )),
            $this->button('move', Heroicon::OutlinedArrowRightCircle, 'primary')
                ->visible(fn (Shipment $record): bool => TripRules::forStaff($record) !== [])->modalWidth('md')
                ->schema([
                    Select::make('status')->label(__('shipments.fields.new_status'))->required()
                        ->options(fn (Shipment $record): array => collect(TripRules::forStaff($record))->mapWithKeys(fn (ShipmentStatus $to): array => [$to->value => $to->getLabel()])->all()),
                    Textarea::make('note')->label(__('shipments.fields.note'))->rows(2)->maxLength(500),
                ])
                ->action(fn (Shipment $record, array $data, MoveShipment $move) => $this->change(
                    fn () => $move($record, ShipmentStatus::from($data['status']), ViewLoad::by(), note: $data['note'] ?? null),
                )),
            $this->button('expected', Heroicon::OutlinedCalendarDays)->label(__('partners.expected.action'))->modalWidth('md')
                ->visible(fn (Shipment $record): bool => $record->status === ShipmentStatus::Planned || ($record->status->isLive() && $record->status !== ShipmentStatus::Arrived))
                ->fillForm(fn (Shipment $record): array => ['day' => $record->expected_on?->toDateString()])
                ->schema([DatePicker::make('day')->label(__('partners.expected.day'))->helperText(__('partners.expected.hint'))->rule(fn (): string => 'after_or_equal:'.Load::today())
                    ->validationMessages(['after_or_equal' => __('loads.errors.past')])])
                ->action(fn (Shipment $record, array $data, SetExpectedArrival $expect) => $this->change(
                    fn () => $expect($record, $data['day'] ? Carbon::parse($data['day']) : null, ViewLoad::by()),
                )),
            $this->button('note', Heroicon::OutlinedPencilSquare)->modalWidth('md')
                ->schema([Textarea::make('note')->label(__('shipments.fields.note'))->required()->rows(3)->maxLength(500)])
                ->action(fn (Shipment $record, array $data) => $this->change(
                    fn () => Journal::write($record, ShipmentEventType::Note, ViewLoad::by(), ['note' => $data['note']]),
                )),
            $this->button('cancel', Heroicon::OutlinedXCircle, 'danger')
                ->visible(fn (Shipment $record): bool => $record->status === ShipmentStatus::Planned || $record->status->isLive())
                ->modalDescription(__('shipments.actions.cancel_confirm'))->modalWidth('md')
                ->schema([Textarea::make('reason')->label(__('shipments.fields.reason'))->required()->rows(3)->maxLength(500)])
                ->action(fn (Shipment $record, array $data, CancelShipment $cancel) => $this->change(fn () => $cancel($record, ViewLoad::by(), $data['reason']))),
        ];
    }

    private function button(string $name, Heroicon $icon, string $color = 'gray'): Action
    {
        return Action::make($name)->label(__("shipments.actions.{$name}"))->icon($icon)->color($color)->authorize('update');
    }

    /** @param Closure(): mixed $do */
    private function change(Closure $do): void
    {
        Attempt::run($do, __('shipments.actions.done'));
        $this->getRecord()->refresh();
    }
}
