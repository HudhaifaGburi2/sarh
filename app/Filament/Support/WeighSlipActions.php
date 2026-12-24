<?php

namespace App\Filament\Support;

use App\Certificates\CertificateFacts;
use App\Enums\ShipmentPaperKind;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Models\Shipment;
use App\Shipments\Papers\SendPaper;
use App\Support\Digits;
use App\WeighSlips\RecordWeighSlip;
use App\WeighSlips\SlipFacts;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** ورقة القبان on a shipment's page: compare with the photo, confirm or correct, add the photo. */
final class WeighSlipActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::confirm(), self::photo()];
    }

    private static function confirm(): Action
    {
        $tz = (string) config('sarh.display_timezone');

        return self::button('confirm', Heroicon::OutlinedCheckBadge)
            ->label(fn (Shipment $record): string => __('weighing.actions.'.($record->weighSlip === null ? 'enter' : ($record->weighSlip->isConfirmed() ? 'change' : 'confirm'))))
            ->color(fn (Shipment $record): string => $record->weighSlip && ! $record->weighSlip->isConfirmed() ? 'success' : 'gray')
            ->modalWidth('lg')->modalSubmitActionLabel(__('weighing.actions.confirm'))
            ->modalDescription(fn (Shipment $record): ?HtmlString => ($paper = $record->paper(ShipmentPaperKind::WeighSlip)) ? new HtmlString(sprintf(
                '<a href="%s" target="_blank" rel="noopener" style="text-decoration: underline; font-weight: 600;">%s</a>',
                e(route('filament.admin.shipment-paper', $paper)), e(__('certificates.actions.open_photo')),
            )) : null)
            ->fillForm(fn (Shipment $record): array => [
                ...$record->weighSlip?->only(['slip_no', 'empty_kg', 'total_kg', 'net_kg']) ?? [], 'weighed_on' => $record->weighSlip?->weighed_on?->toDateString(),
            ])
            ->schema([Grid::make(2)->schema([
                TextInput::make('slip_no')->label(__('weighing.fields.slip_no'))->maxLength(60)->extraInputAttributes(['dir' => 'ltr']),
                DatePicker::make('weighed_on')->label(__('weighing.fields.weighed_on'))->maxDate(fn () => now($tz)->endOfDay()),
                self::kg('empty_kg'),
                self::kg('total_kg'),
                self::kg('net_kg')->required()->helperText(__('weighing.hints.kg'))->columnSpanFull()
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if ((new SlipFacts(emptyKg: self::number($get('empty_kg')), totalKg: self::number($get('total_kg')), netKg: self::number($value)))->sumIsWrong()) {
                            $fail(__('weighing.problem.sum_wrong'));
                        }
                    }),
            ])])
            ->action(fn (Shipment $record, array $data, RecordWeighSlip $save) => Attempt::run(fn () => $save->confirm($record, new SlipFacts(
                number: CertificateFacts::code((string) $data['slip_no']), weighedOn: $data['weighed_on'] ?: null,
                emptyKg: self::number($data['empty_kg']), totalKg: self::number($data['total_kg']), netKg: self::number($data['net_kg']),
                // What the slip says beside the weights stays, and is still held against the trip.
                driverName: $record->weighSlip?->driver_name, plate: $record->weighSlip?->plate,
            ), ViewLoad::by()), __('weighing.actions.saved')));
    }

    private static function photo(): Action
    {
        return self::button('photo', Heroicon::OutlinedCamera)->color('gray')->modalWidth('md')
            ->schema([FileUpload::make('file')->label(__('certificates.fields.photo'))->image()->maxSize(15360)->required()->storeFiles(false)->preventFilePathTampering()])
            ->action(function (Shipment $record, array $data, SendPaper $send): void {
                /** @var TemporaryUploadedFile $file */
                $file = $data['file'];
                Attempt::run(fn () => $send($record, ShipmentPaperKind::WeighSlip, $file, ViewLoad::by()), __('certificates.actions.photo_saved'));
            });
    }

    /** Kilograms, as on the slip. Everywhere else staff type tons, so 25.1 is refused, not guessed. */
    private static function kg(string $name): TextInput
    {
        return TextInput::make($name)->label(__("weighing.fields.{$name}"))->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric'])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (filled($value) && self::number($value) === null) {
                    $fail(__('weighing.errors.kg'));
                }
            });
    }

    private static function number(mixed $typed): ?int
    {
        $text = Digits::number((string) $typed);

        return preg_match('/^[1-9]\d{3,5}$/', $text) ? (int) $text : null;
    }

    private static function button(string $name, Heroicon $icon): Action
    {
        return Action::make("weigh_slip_{$name}")->label(__("weighing.actions.{$name}"))->icon($icon)->authorize('update')
            ->visible(fn (Shipment $record): bool => RecordWeighSlip::isOpen($record))->after(fn (Shipment $record) => $record->refresh());
    }
}
