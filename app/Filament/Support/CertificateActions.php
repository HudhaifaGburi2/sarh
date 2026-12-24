<?php

namespace App\Filament\Support;

use App\Certificates\CertificateFacts;
use App\Certificates\ConfirmCertificate;
use App\Certificates\RecordCertificate;
use App\Certificates\VoidCertificate;
use App\Enums\CertificateBasis;
use App\Enums\CertificateProblem;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Models\LoadingCertificate;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Shipments\Papers\SendPaper;
use App\Support\Digits;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** البوجر on a shipment's page: enter or correct it, accept it, take it back, add its photo. */
final class CertificateActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::confirm(), self::enter(), self::photo(), self::void()];
    }

    private static function enter(): Action
    {
        $tz = (string) config('sarh.display_timezone');

        return self::button('enter', Heroicon::OutlinedDocumentCheck)
            ->label(fn (Shipment $record): string => __('certificates.actions.'.($record->certificate ? 'review' : 'enter')))
            ->visible(fn (Shipment $record): bool => self::isOpen($record) && ! $record->certificate?->isConfirmed())
            ->modalWidth('2xl')->modalSubmitActionLabel(__('certificates.actions.save'))
            ->modalDescription(fn (Shipment $record): ?HtmlString => self::photoLink($record))
            ->fillForm(function (Shipment $record): array {
                $facts = $record->certificate?->facts();

                return [
                    'certificate_no' => $facts?->number, 'issued_on' => $facts?->issuedOn, 'net_kg' => $facts?->netKg, 'volume_l' => $facts?->volumeL,
                    'seals' => $facts->seals ?? [], 'left_at' => $facts?->leftAt,
                ];
            })
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('certificate_no')->label(__('certificates.fields.certificate_no'))->required()->maxLength(60)->extraInputAttributes(['dir' => 'ltr']),
                    DatePicker::make('issued_on')->label(__('certificates.fields.issued_on'))->required()
                        ->maxDate(fn () => now($tz)->endOfDay())->validationMessages(['before_or_equal' => __('certificates.problem.date_future')]),
                    TonsInput::make('net_kg', 100)->label(__('certificates.fields.net_kg'))->required(),
                    TextInput::make('volume_l')->label(__('certificates.fields.volume_l'))->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric'])
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && ! preg_match('/^\d{3,6}$/', Digits::number((string) $value))) {
                                $fail(__('driver.errors.check'));
                            }
                        }),
                    TagsInput::make('seals')->label(__('certificates.fields.seals'))->helperText(__('certificates.hints.seals'))->placeholder('')->splitKeys(['Tab', ' ', ','])->columnSpanFull(),
                    DateTimePicker::make('left_at')->label(__('certificates.fields.left_at'))->helperText(__('certificates.hints.left_at'))->seconds(false)->timezone($tz)
                        // What is typed is checked as it stands, in the office's time.
                        ->beforeOrEqual(fn (): string => now($tz)->format('Y-m-d H:i'))
                        ->validationMessages(['before_or_equal' => __('certificates.problem.left_future')]),
                ]),
            ])
            ->action(function (Shipment $record, array $data, RecordCertificate $save): void {
                $before = $record->certificate?->facts();
                $certificate = Attempt::quietly(fn () => $save($record, new CertificateFacts(
                    number: CertificateFacts::code($data['certificate_no']), issuedOn: $data['issued_on'],
                    // What the manufacturer wrote beside it stays, and is still held against the trip.
                    driverName: $before?->driverName, plate: $before?->plate, product: $before?->product, consignee: $before?->consignee,
                    volumeL: (int) Digits::number((string) $data['volume_l']) ?: null, netKg: $data['net_kg'],
                    seals: CertificateFacts::sealsIn(implode(' ', $data['seals'] ?? [])),
                    leftAt: filled($data['left_at']) ? now()->parse($data['left_at'])->toImmutable() : null,
                ), CertificateBasis::Staff, ViewLoad::by()));

                Notification::make()->title(__('certificates.actions.'.($certificate->isConfirmed() ? 'saved_confirmed' : 'saved_review')))
                    ->body($certificate->isConfirmed() ? null : self::problems($certificate))
                    ->status($certificate->isConfirmed() ? 'success' : 'warning')->send();
            });
    }

    private static function confirm(): Action
    {
        return self::button('confirm', Heroicon::OutlinedCheckBadge, 'success')
            ->visible(fn (Shipment $record): bool => self::isOpen($record) && $record->certificate && ! $record->certificate->isConfirmed() && ! $record->certificate->isBlocked())
            ->requiresConfirmation()
            ->modalDescription(fn (Shipment $record): string => $record->certificate?->problems->isNotEmpty()
                ? __('certificates.actions.confirm_text').' '.self::problems($record->certificate) : self::summary($record->certificate))
            ->action(fn (Shipment $record, ConfirmCertificate $confirm) => Attempt::run(
                fn () => $confirm($record->certificate()->firstOrFail(), ViewLoad::by()), __('certificates.actions.saved_confirmed'),
            ));
    }

    private static function photo(): Action
    {
        return self::button('photo', Heroicon::OutlinedCamera)
            ->visible(fn (Shipment $record): bool => self::isOpen($record) && ! ($record->certificate?->isConfirmed() && $record->paper(ShipmentPaperKind::Certificate)))
            ->modalWidth('md')
            ->schema([FileUpload::make('file')->label(__('certificates.fields.photo'))->image()->maxSize(15360)->required()->storeFiles(false)->preventFilePathTampering()])
            ->action(function (Shipment $record, array $data, SendPaper $send): void {
                /** @var TemporaryUploadedFile $file */
                $file = $data['file'];
                Attempt::run(fn () => $send($record, ShipmentPaperKind::Certificate, $file, ViewLoad::by()), __('certificates.actions.photo_saved'));
            });
    }

    private static function void(): Action
    {
        return self::button('void', Heroicon::OutlinedNoSymbol, 'danger')
            ->visible(fn (Shipment $record): bool => $record->certificate && $record->status !== ShipmentStatus::Closed)
            ->modalDescription(__('certificates.actions.void_text'))->modalWidth('md')
            ->schema([Textarea::make('reason')->label(__('certificates.fields.reason'))->required()->rows(3)->maxLength(500)])
            ->action(fn (Shipment $record, array $data, VoidCertificate $void) => Attempt::run(
                fn () => $void($record->certificate()->firstOrFail(), ViewLoad::by(), $data['reason']), __('shipments.actions.done'),
            ));
    }

    private static function button(string $name, Heroicon $icon, string $color = 'gray'): Action
    {
        return Action::make("certificate_{$name}")->label(__("certificates.actions.{$name}"))->icon($icon)->color($color)->authorize('update')
            ->after(fn (Shipment $record) => $record->refresh());
    }

    private static function isOpen(Shipment $shipment): bool
    {
        return $shipment->needsCertificate() && $shipment->driver_id !== null && ! in_array($shipment->status, [ShipmentStatus::Planned, ShipmentStatus::Cancelled, ShipmentStatus::Closed], true);
    }

    /** What was wrong, in one line. */
    public static function problems(LoadingCertificate $certificate): string
    {
        return $certificate->problems->map(fn (CertificateProblem $problem): string => $problem->label())->implode(' ');
    }

    private static function summary(?LoadingCertificate $certificate): string
    {
        return implode(' · ', array_filter([$certificate?->certificate_no, $certificate?->issued_on?->format('Y-m-d')]));
    }

    private static function photoLink(Shipment $shipment): ?HtmlString
    {
        $paper = $shipment->paper(ShipmentPaperKind::Certificate);

        return $paper instanceof ShipmentPaper ? new HtmlString(sprintf(
            '<a href="%s" target="_blank" rel="noopener" style="text-decoration: underline; font-weight: 600;">%s</a>',
            e(route('filament.admin.shipment-paper', $paper)), e(__('certificates.actions.open_photo')),
        )) : null;
    }
}
