<?php

namespace App\Filament\Support;

use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Models\Shipment;
use App\Shipments\ConfirmDelivery;
use App\Shipments\Papers\SendPaper;
use App\Shipments\TripRules;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** The delivery on a shipment's page: what arrived, and the photo of the receipt. */
final class DeliveryActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::confirm(), self::receipt()];
    }

    private static function confirm(): Action
    {
        return self::button('confirm', Heroicon::OutlinedCheckBadge)
            ->label(fn (Shipment $record): string => __('shipments.actions.delivery_'.($record->delivery_confirmed_at ? 'change' : 'confirm')))
            ->color(fn (Shipment $record): string => $record->delivery_confirmed_at ? 'gray' : 'success')
            ->visible(fn (Shipment $record): bool => in_array($record->status, [ShipmentStatus::Arrived, ShipmentStatus::Delivered], true))
            ->modalWidth('md')->modalSubmitActionLabel(__('certificates.actions.save'))
            ->fillForm(fn (Shipment $record): array => [
                'received_kg' => $record->received_kg, 'seals_intact' => $record->seals_intact === null ? null : (int) $record->seals_intact, 'delivery_note' => $record->delivery_note,
            ])
            ->schema([
                TonsInput::make('received_kg', 100)->label(__('shipments.fields.received_kg'))->helperText(__('shipments.actions.delivery_hint')),
                Radio::make('seals_intact')->label(__('shipments.fields.seals_intact'))->live()
                    ->options([1 => __('shipments.delivery.seals_intact'), 0 => __('shipments.delivery.seals_broken')])
                    // A tank without a certificate has no seals that we know of.
                    ->required(fn (Shipment $record): bool => $record->needsCertificate()),
                Textarea::make('delivery_note')->label(__('shipments.fields.delivery_note'))->rows(2)->maxLength(300)
                    ->required(fn (Get $get): bool => in_array($get('seals_intact'), [0, '0'], true)),
            ])
            ->action(fn (Shipment $record, array $data, ConfirmDelivery $confirm) => Attempt::run(
                fn () => $confirm($record, ViewLoad::by(), $data['received_kg'], filled($data['seals_intact']) ? (bool) $data['seals_intact'] : null, $data['delivery_note'] ?? null),
                __('shipments.actions.delivery_done'),
            ));
    }

    private static function receipt(): Action
    {
        return self::button('receipt', Heroicon::OutlinedCamera)
            ->visible(fn (Shipment $record): bool => $record->status === ShipmentStatus::Delivered || $record->status->isLive() && TripRules::isLoaded($record))
            ->modalWidth('md')
            ->schema([FileUpload::make('file')->label(__('certificates.fields.photo'))->image()->maxSize(15360)->required()->storeFiles(false)->preventFilePathTampering()])
            ->action(function (Shipment $record, array $data, SendPaper $send): void {
                /** @var TemporaryUploadedFile $file */
                $file = $data['file'];
                Attempt::run(fn () => $send($record, ShipmentPaperKind::Receipt, $file, ViewLoad::by()), __('certificates.actions.photo_saved'));
            });
    }

    private static function button(string $name, Heroicon $icon): Action
    {
        return Action::make("delivery_{$name}")->label(__("shipments.actions.delivery_{$name}"))->icon($icon)->color('gray')->authorize('update')
            ->after(fn (Shipment $record) => $record->refresh());
    }
}
