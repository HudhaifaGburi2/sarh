<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Drivers\DriverProfile;
use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Support\Attempt;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Models\User;
use App\Support\WhatsApp;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewDriver extends ViewRecord
{
    protected static string $resource = DriverResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')->label(__('logistics.actions.approve'))->icon(Heroicon::OutlinedCheck)->color('success')
                ->authorize('update')
                ->visible(fn (Driver $record): bool => $record->status !== DriverStatus::Approved)
                ->disabled(fn (Driver $record): bool => ! ReviewDriver::canApprove($record))
                ->tooltip(fn (Driver $record): ?string => ReviewDriver::canApprove($record) ? null : __('logistics.actions.approve_missing'))
                ->requiresConfirmation()
                ->modalDescription(fn (Driver $record): string => __(DriverProfile::hasLicence($record) ? 'logistics.actions.approve_hint' : 'logistics.actions.approve_no_licence'))
                ->action(fn (Driver $record) => $this->decided($record, fn (ReviewDriver $review, User $staff) => $review->approve($record, $staff))),
            $this->withReason('reject', Heroicon::OutlinedArrowUturnLeft, 'warning')
                ->visible(fn (Driver $record): bool => in_array($record->status, [DriverStatus::Submitted, DriverStatus::Approved], true)),
            $this->withReason('suspend', Heroicon::OutlinedNoSymbol, 'danger')
                ->visible(fn (Driver $record): bool => $record->status !== DriverStatus::Suspended),
            ActionGroup::make([
                Action::make('message')->label(__('logistics.actions.message'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->authorize('update')->url(fn (Driver $record): string => self::messageLink($record))->openUrlInNewTab(),
                Action::make('ours')->label(__('permits.via_trader.open'))->icon(Heroicon::OutlinedUserPlus)->authorize('update')
                    ->visible(fn (Driver $record): bool => $record->via_trader)->requiresConfirmation()->modalDescription(__('permits.via_trader.open_text'))
                    ->action(function (Driver $record): void {
                        $record->forceFill(['via_trader' => false])->save();
                        activity('drivers')->performedOn($record)->causedBy(auth()->user())->event('made_ours')->log('made_ours');
                        Notification::make()->title(__('logistics.actions.done'))->success()->send();
                    }),
                Action::make('private')->label(__('logistics.actions.private'))->icon(Heroicon::OutlinedIdentification)
                    ->authorize('viewPrivate')
                    ->modalDescription(__('logistics.actions.private_logged'))->modalSubmitAction(false)
                    ->mountUsing(fn (Driver $record) => activity('drivers')->performedOn($record)->causedBy(auth()->user())->event('viewed_private')->log('viewed_private'))
                    ->schema(array_map(
                        fn (string $field): TextEntry => TextEntry::make("privateDetails.{$field}")->label(__("logistics.fields.{$field}"))->placeholder('—')->copyable(),
                        DriverPrivateDetail::FIELDS,
                    )),
                EditAction::make(),
                Action::make('delete')->label(__('filament-actions::delete.single.label'))->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->authorize('delete')->requiresConfirmation()->modalDescription(__('logistics.actions.delete_hint'))
                    ->action(function (Driver $record, ReviewDriver $review): void {
                        Attempt::run(fn () => $review->delete($record));
                        $this->redirect(DriverResource::getUrl());
                    }),
            ]),
        ];
    }

    private function withReason(string $name, Heroicon $icon, string $color): Action
    {
        return Action::make($name)->label(__("logistics.actions.{$name}"))->icon($icon)->color($color)
            ->authorize('update')->modalWidth('md')
            ->schema([
                Textarea::make('reason')->label(__('logistics.fields.reason'))->helperText($name === 'reject' ? __('logistics.actions.reason_hint') : null)
                    ->required()->maxLength(500)->rows(3),
            ])
            ->action(fn (Driver $record, array $data) => $this->decided($record, fn (ReviewDriver $review, User $staff) => $name === 'reject'
                ? $review->reject($record, $staff, $data['reason'])
                : $review->suspend($record, $staff, $data['reason'])));
    }

    private function decided(Driver $record, Closure $decide): void
    {
        /** @var User $staff */
        $staff = auth()->user();
        Attempt::quietly(fn () => $decide(app(ReviewDriver::class), $staff));

        Notification::make()->title(__('logistics.actions.done'))->success()
            ->actions([Action::make('message')->label(__('logistics.actions.message'))->url(self::messageLink($record))->openUrlInNewTab()])
            ->send();
    }

    /** In the driver's own language. */
    private static function messageLink(Driver $driver): string
    {
        $locale = $driver->user->locale ?? 'ar';
        $key = in_array($driver->status, [DriverStatus::Approved, DriverStatus::Rejected], true) ? $driver->status->value : 'other';

        return WhatsApp::to((string) $driver->user->phone_e164, __("logistics.whatsapp.{$key}", [
            'name' => $driver->full_name ?? '',
            'reason' => (string) $driver->rejection_reason,
            'url' => route('driver.app', $locale === 'ar' ? null : $locale),
        ], $locale));
    }
}
