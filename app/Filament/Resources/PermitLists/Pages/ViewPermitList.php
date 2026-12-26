<?php

namespace App\Filament\Resources\PermitLists\Pages;

use App\Certificates\Sheet\SheetNotRead;
use App\Drivers\DriverSheet;
use App\Enums\DriverStatus;
use App\Enums\PermitStatus;
use App\Filament\Resources\PermitLists\PermitListResource;
use App\Filament\Support\Attempt;
use App\Filament\Support\DriverSheetActions;
use App\Filament\Support\LogisticsFields;
use App\Models\Driver;
use App\Models\PermitList;
use App\Models\User;
use App\Permits\AddNames;
use App\Permits\RunPermit;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewPermitList extends ViewRecord
{
    protected static string $resource = PermitListResource::class;

    protected function getHeaderActions(): array
    {
        $is = fn (PermitStatus ...$status): Closure => fn (PermitList $record): bool => in_array($record->shownStatus(), $status, true);

        return [
            $this->button('import', Heroicon::OutlinedArrowUpTray)->visible($is(PermitStatus::Draft))->modalWidth('md')
                ->schema([PermitListResource::file()->required()])
                ->action(function (PermitList $record, array $data): void {
                    self::import($record, $data['file']);
                    $this->dispatch('names-changed');
                }),
            $this->button('add_drivers', Heroicon::OutlinedUserPlus)->visible($is(PermitStatus::Draft))->modalWidth('md')
                ->schema([LogisticsFields::driver('drivers')->label(__('permits.fields.drivers'))->multiple()->required()
                    ->getOptionLabelsUsing(fn (array $values): array => Driver::query()->with('vehicle')->findMany($values)->mapWithKeys(fn (Driver $driver): array => [$driver->id => LogisticsFields::driverLabel($driver)])->all())])
                ->action(function (PermitList $record, array $data, AddNames $add): void {
                    self::added(Attempt::quietly(fn (): array => $add->fromDrivers($record, Driver::query()->where('status', DriverStatus::Approved)->findMany($data['drivers']))));
                    $this->dispatch('names-changed');
                }),
            $this->button('send', Heroicon::OutlinedPaperAirplane, 'success')->visible($is(PermitStatus::Draft))->requiresConfirmation()->modalDescription(__('permits.actions.send_text'))
                ->action(fn (PermitList $record, RunPermit $run) => $this->change(fn () => $run->send($record))),
            $this->button('approve', Heroicon::OutlinedShieldCheck, 'success')->visible($is(PermitStatus::Sent))->modalWidth('md')->modalDescription(__('permits.actions.approve_text'))
                ->schema([PermitListResource::endsOn()])
                ->action(fn (PermitList $record, array $data, RunPermit $run) => $this->change(fn () => $run->approve($record, $data['ends_on']))),
            Action::make('download')->label(__('permits.actions.download'))->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->visible(fn (PermitList $record): bool => DriverSheetActions::may() && $record->names()->exists())
                ->requiresConfirmation()->modalDescription(__('driver_sheet.text'))
                ->action(fn (PermitList $record): StreamedResponse => DriverSheet::permit($record, self::staff())),
            $this->button('renew', Heroicon::OutlinedArrowPath)->visible($is(PermitStatus::Approved, PermitStatus::Ended))->requiresConfirmation()->modalDescription(__('permits.actions.renew_text'))
                ->action(fn (PermitList $record, RunPermit $run) => $this->redirect(PermitListResource::getUrl('view', ['record' => $run->renew($record, self::staff())]))),
            ActionGroup::make([
                EditAction::make(),
                $this->button('take_back', Heroicon::OutlinedArrowUturnLeft)->visible($is(PermitStatus::Sent))->requiresConfirmation()->modalDescription(__('permits.actions.take_back_text'))
                    ->action(fn (PermitList $record, RunPermit $run) => $this->change(fn () => $run->takeBack($record))),
                $this->button('change_end', Heroicon::OutlinedCalendar)->visible($is(PermitStatus::Approved))->modalWidth('md')
                    ->fillForm(fn (PermitList $record): array => ['ends_on' => $record->ends_on?->toDateString()])->schema([PermitListResource::endsOn()])
                    ->action(fn (PermitList $record, array $data, RunPermit $run) => $this->change(fn () => $run->approve($record, $data['ends_on']))),
                $this->button('end', Heroicon::OutlinedNoSymbol, 'danger')->visible($is(PermitStatus::Sent, PermitStatus::Approved))->requiresConfirmation()->modalDescription(__('permits.actions.end_text'))
                    ->action(fn (PermitList $record, RunPermit $run) => $this->change(fn () => $run->end($record))),
            ]),
        ];
    }

    /** Says what came of the file, also when it could not be read. */
    public static function import(PermitList $list, TemporaryUploadedFile $file): void
    {
        try {
            self::added(app(AddNames::class)->fromFile($list, $file->getRealPath()));
        } catch (SheetNotRead $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        } finally {
            // Full of ID numbers, and read: it does not wait a day to be cleaned up.
            $file->delete();
        }
    }

    /** @param array{added: int, repeated: int} $result */
    private static function added(array $result): void
    {
        Notification::make()->title(__('permits.actions.imported', $result))->success()->send();
    }

    private static function staff(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function button(string $name, Heroicon $icon, string $color = 'gray'): Action
    {
        return Action::make($name)->label(__("permits.actions.{$name}"))->icon($icon)->color($color)->authorize('update');
    }

    /** @param Closure(): mixed $do */
    private function change(Closure $do): void
    {
        Attempt::run($do, __('permits.actions.done'));
        $this->getRecord()->refresh();
        $this->dispatch('names-changed');
    }
}
