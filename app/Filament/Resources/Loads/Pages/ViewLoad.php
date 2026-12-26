<?php

namespace App\Filament\Resources\Loads\Pages;

use App\Enums\LoadStatus;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Support\Attempt;
use App\Filament\Support\DriverSheetActions;
use App\Filament\Support\LogisticsFields;
use App\Loads\AcceptLoad;
use App\Loads\GroupMessage;
use App\Loads\RunLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Models\User;
use App\Support\Origin;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;

/** @property Load $record */
class ViewLoad extends ViewRecord
{
    protected static string $resource = LoadResource::class;

    public function getTitle(): string
    {
        return LoadResource::getRecordTitle($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $is = fn (LoadStatus ...$status): Closure => fn (Load $record): bool => in_array($record->status, $status, true);

        return [
            $this->button('publish', Heroicon::OutlinedMegaphone, 'success')
                ->visible($is(LoadStatus::Draft))->requiresConfirmation()->modalDescription(fn (Load $record): string => implode(' ', array_filter([__('loads.actions.publish_confirm'), LogisticsFields::tooMany($record->order, $record->trucks_needed, $record->planned_kg_per_truck)])))
                ->action(fn (Load $record, RunLoad $run) => $this->change(fn () => $run->publish($record))),
            Action::make('share')->label(__('loads.actions.share'))->icon(Heroicon::OutlinedShare)->color('success')
                ->visible($is(LoadStatus::Open))
                ->url(fn (Load $record): string => 'https://wa.me/?text='.rawurlencode(GroupMessage::for($record)))->openUrlInNewTab(),
            $this->button('add_driver', Heroicon::OutlinedUserPlus)
                ->visible($is(LoadStatus::Open, LoadStatus::Filled))->modalDescription(__('loads.actions.add_driver_hint'))->modalWidth('md')
                ->schema([LogisticsFields::driver()->required()])
                ->action(fn (Load $record, array $data, AcceptLoad $accept) => $this->change(fn () => $accept($record, Driver::query()->with('user')->findOrFail($data['driver_id']), self::by()))),
            $this->button('set_trucks', Heroicon::OutlinedTruck)
                ->visible(fn (Load $record): bool => ! $record->status->isPrivate() && $record->status !== LoadStatus::Cancelled)->modalWidth('md')
                ->fillForm(fn (Load $record): array => ['trucks_needed' => $record->trucks_needed])
                ->schema([TextInput::make('trucks_needed')->label(__('loads.fields.trucks_needed'))->integer()->minValue(1)->maxValue(500)->required()])
                ->action(function (Load $record, array $data, RunLoad $run): void {
                    $this->change(fn () => $run->setTrucks($record, (int) $data['trucks_needed']));

                    // What is announced is counted already.
                    if ($record->order && ($tooMany = LogisticsFields::tooMany($record->order->refresh(), $record->refresh()->trucks_needed, $record->planned_kg_per_truck, $record->trucks_needed * $record->planned_kg_per_truck))) {
                        Notification::make()->title($tooMany)->warning()->persistent()->send();
                    }
                }),
            DriverSheetActions::forTrips()->visible(fn (Load $record): bool => ! $record->status->isPrivate() && DriverSheetActions::may()),
            ActionGroup::make([
                EditAction::make(),
                $this->button('close', Heroicon::OutlinedLockClosed)
                    ->visible($is(LoadStatus::Open, LoadStatus::Filled))->requiresConfirmation()->modalDescription(__('loads.actions.close_confirm'))
                    ->action(fn (Load $record, RunLoad $run) => $this->change(fn () => $run->close($record))),
                $this->button('reopen', Heroicon::OutlinedLockOpen)
                    ->visible($is(LoadStatus::Closed))->modalWidth('md')
                    ->fillForm(fn (Load $record): array => ['loading_to' => $record->loading_to->toDateString()])
                    ->schema([DatePicker::make('loading_to')->label(__('loads.fields.loading_to'))->required()
                        ->rule(fn (Load $record): string => 'after_or_equal:'.max(Load::today(), $record->loading_from->toDateString()))
                        ->validationMessages(['after_or_equal' => fn (Load $record): string => __($record->loading_from->toDateString() > Load::today() ? 'loads.errors.window' : 'loads.errors.past')])])
                    ->action(fn (Load $record, array $data, RunLoad $run) => $this->change(fn () => $run->reopen($record, $data['loading_to']))),
                $this->button('next_round', Heroicon::OutlinedDocumentDuplicate)
                    ->visible(fn (Load $record): bool => ! $record->status->isPrivate())->modalDescription(__('loads.actions.next_round_hint'))->modalWidth('md')
                    ->schema([
                        TextInput::make('trucks_needed')->label(__('loads.fields.trucks_needed'))->integer()->minValue(1)->maxValue(500)->required(),
                        DatePicker::make('loading_from')->label(__('loads.fields.loading_from'))->required()
                            ->rule('after_or_equal:'.Load::today())->validationMessages(['after_or_equal' => __('loads.errors.past')]),
                        DatePicker::make('loading_to')->label(__('loads.fields.loading_to'))->required()->afterOrEqual('loading_from')
                            ->validationMessages(['after_or_equal' => __('loads.errors.window')]),
                    ])
                    ->action(function (Load $record, array $data, RunLoad $run): void {
                        $this->redirect(LoadResource::getUrl('view', ['record' => Attempt::run(fn (): Load => $run->nextRound($record, $data, self::by()))]));
                    }),
                $this->button('cancel', Heroicon::OutlinedXCircle, 'danger')
                    ->visible(fn (Load $record): bool => $record->status !== LoadStatus::Cancelled)->modalDescription(__('loads.actions.cancel_confirm'))->modalWidth('md')
                    ->schema([Textarea::make('reason')->label(__('loads.fields.reason'))->required()->maxLength(500)->rows(3)])
                    ->action(fn (Load $record, array $data, RunLoad $run) => $this->change(fn () => $run->cancel($record, self::by(), $data['reason']))),
            ]),
        ];
    }

    public static function by(): Origin
    {
        /** @var User $staff */
        $staff = auth()->user();

        return Origin::staff($staff);
    }

    /** The list of drivers below and this page change together. */
    #[On('load-changed')]
    public function reload(): void
    {
        $this->getRecord()->refresh();
    }

    private function button(string $name, Heroicon $icon, string $color = 'gray'): Action
    {
        return Action::make($name)->label(__("loads.actions.{$name}"))->icon($icon)->color($color)->authorize('update');
    }

    /** @param Closure(): mixed $do */
    private function change(Closure $do): void
    {
        Attempt::run($do);
        $this->reload();
        $this->dispatch('load-changed');
    }
}
