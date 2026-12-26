<?php

namespace App\Filament\Support;

use App\Customs\AddPaper;
use App\Customs\AskDriver;
use App\Customs\MoveClearance;
use App\Customs\OpenClearance;
use App\Customs\Pack;
use App\Customs\RemovePaper;
use App\Customs\UpdateClearance;
use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Enums\CustomsPaperKind;
use App\Enums\OrganizationType;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Models\CustomsClearance;
use App\Models\CustomsPaper;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\Site;
use App\Support\WhatsApp;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** The buttons of a customs file: its steps, its papers, and opening one on a shipment's page. */
final class CustomsActions
{
    /** @return list<Action|ActionGroup> */
    public static function steps(): array
    {
        return [
            self::step('submit', Heroicon::OutlinedPaperAirplane, 'primary', ClearanceStatus::Submitted, [self::declarationNo()->required()],
                fn (MoveClearance $move, CustomsClearance $record, array $data) => $move->submit($record, ViewLoad::by(), $data['declaration_no']))
                ->label(fn (CustomsClearance $record): string => __('customs.actions.'.match ($record->status) {
                    ClearanceStatus::Query => 'answered', ClearanceStatus::Cleared => 'take_back', default => 'submit'
                }))
                ->color(fn (CustomsClearance $record): string => $record->status === ClearanceStatus::Cleared ? 'gray' : 'primary'),
            self::step('clear', Heroicon::OutlinedCheckBadge, 'success', ClearanceStatus::Cleared, [self::declarationNo()->required(), self::usd('fee_usd')->helperText(__('customs.hints.fee'))],
                fn (MoveClearance $move, CustomsClearance $record, array $data) => $move->clear($record, ViewLoad::by(), $data['declaration_no'], self::amount($data['fee_usd']))),
            self::step('ask', Heroicon::OutlinedQuestionMarkCircle, 'warning', ClearanceStatus::Query, [self::text('question')],
                fn (MoveClearance $move, CustomsClearance $record, array $data) => $move->ask($record, ViewLoad::by(), $data['question'])),
            self::step('reject', Heroicon::OutlinedXCircle, 'danger', ClearanceStatus::Rejected, [self::text('reason')],
                fn (MoveClearance $move, CustomsClearance $record, array $data) => $move->reject($record, ViewLoad::by(), $data['reason'])),
            ActionGroup::make([self::details(), self::tellBroker(), self::askDriver(), self::cancel()]),
        ];
    }

    /** @return list<Action> */
    public static function papers(): array
    {
        return [
            self::button('add', Heroicon::OutlinedDocumentPlus)->modalWidth('md')
                ->visible(fn (CustomsClearance $record): bool => $record->status !== ClearanceStatus::Cancelled)
                ->schema([
                    Select::make('kind')->label(__('customs.fields.kind'))->required()->native(false)
                        ->options(collect(CustomsPaperKind::uploaded())->mapWithKeys(fn (CustomsPaperKind $kind): array => [$kind->value => $kind->label()])->all()),
                    FileUpload::make('file')->label(__('customs.fields.file'))->helperText(__('customs.hints.file'))
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'])->maxSize(15360)->required()->storeFiles(false)->preventFilePathTampering(),
                    TextInput::make('number')->label(__('customs.fields.number'))->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                    Toggle::make('for_order')->label(__('customs.fields.for_order'))->helperText(__('customs.hints.for_order'))->visible(fn (CustomsClearance $record): bool => $record->shipment->order_id !== null),
                ])
                ->action(function (CustomsClearance $record, array $data, AddPaper $add): void {
                    /** @var TemporaryUploadedFile $file */
                    $file = $data['file'];

                    try {
                        Attempt::run(fn () => $add($record, CustomsPaperKind::from($data['kind']), $file, ViewLoad::by(), $data['number'] ?? null, (bool) ($data['for_order'] ?? false)), __('customs.actions.added'));
                    } catch (ValidationException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        throw new Halt;
                    }
                }),
            // Whoever may look at the file may take it; the driver's papers are left out for those who may not see them.
            self::button('download', Heroicon::OutlinedArrowDownTray)->authorize('view')->url(fn (CustomsClearance $record): string => route('filament.admin.customs-pack', $record)),
        ];
    }

    /** Pressed beside a paper in the list, which says which one. */
    public static function remove(): Action
    {
        return self::button('remove', Heroicon::OutlinedTrash, 'danger')->requiresConfirmation()
            ->modalDescription(fn (array $arguments): string => __('customs.actions.'.(CustomsPaper::query()->find($arguments['paper'] ?? 0)?->order_id ? 'remove_order' : 'remove_text')))
            ->action(fn (CustomsClearance $record, array $arguments, RemovePaper $remove) => Attempt::run(fn () => $remove($record, (int) ($arguments['paper'] ?? 0), ViewLoad::by()), __('customs.actions.removed')));
    }

    /** On a shipment's page. */
    public static function open(): Action
    {
        return Action::make('customs_open')->label(__('customs.actions.open'))->icon(Heroicon::OutlinedFolderPlus)->color('gray')->authorize('update')->modalWidth('md')
            ->visible(fn (Shipment $record): bool => ! in_array($record->status, [ShipmentStatus::Cancelled, ShipmentStatus::Closed], true))
            ->fillForm(fn (Shipment $record): array => ['border' => $record->border_site_id, 'direction' => CustomsDirection::Export->value])
            ->schema([
                LogisticsFields::site('border', __('customs.fields.border'), type: SiteType::Border)->helperText(__('customs.hints.border'))->required(),
                Select::make('direction')->label(__('customs.fields.direction'))->options(CustomsDirection::class)->required()->selectablePlaceholder(false),
            ])
            ->action(function (Shipment $record, array $data, OpenClearance $open, Action $action): void {
                $direction = $data['direction'] instanceof CustomsDirection ? $data['direction'] : CustomsDirection::from($data['direction']);
                $clearance = Attempt::quietly(fn () => $open($record, Site::query()->findOrFail($data['border']), ViewLoad::by(), $direction));
                $action->redirect(CustomsClearanceResource::getUrl('view', ['record' => $clearance]));
            });
    }

    /**
     * @param  list<mixed>  $schema
     * @param  Closure(MoveClearance, CustomsClearance, array<string, mixed>): mixed  $do
     */
    private static function step(string $name, Heroicon $icon, string $color, ClearanceStatus $to, array $schema, Closure $do): Action
    {
        return self::button($name, $icon, $color)->modalWidth('md')->schema($schema)
            ->visible(fn (CustomsClearance $record): bool => in_array($to, $record->status->next(), true))
            ->fillForm(fn (CustomsClearance $record): array => ['declaration_no' => $record->declaration_no, 'fee_usd' => $record->fee_usd])
            ->action(fn (CustomsClearance $record, array $data, MoveClearance $move) => Attempt::run(fn () => $do($move, $record, $data), __('customs.actions.done')));
    }

    private static function details(): Action
    {
        return self::button('details', Heroicon::OutlinedPencilSquare)->modalWidth('md')
            ->fillForm(fn (CustomsClearance $record): array => $record->only(['broker_id', 'declaration_no', 'fee_usd', 'usual_usd']))
            ->schema([
                Select::make('broker_id')->label(__('customs.fields.broker'))->placeholder(__('customs.fields.ourselves'))->native(false)
                    ->options(fn (): array => Organization::query()->approved(OrganizationType::Broker)->orderBy('name')->pluck('name', 'id')->all()),
                self::declarationNo(),
                self::usd('fee_usd'),
                self::usd('usual_usd')->helperText(__('customs.hints.usual')),
            ])
            ->action(fn (CustomsClearance $record, array $data, UpdateClearance $update) => Attempt::run(fn () => $update($record, ViewLoad::by(), [
                'broker_id' => $data['broker_id'] ? (int) $data['broker_id'] : null, 'declaration_no' => trim((string) $data['declaration_no']) ?: null,
                'fee_usd' => self::amount($data['fee_usd']), 'usual_usd' => self::amount($data['usual_usd']),
            ]), __('customs.actions.done')));
    }

    /** Opens WhatsApp with the message written. It has the address of the page and no papers: the broker signs in to see them. */
    private static function tellBroker(): Action
    {
        return self::button('tell_broker', Heroicon::OutlinedChatBubbleLeftRight)
            ->visible(fn (CustomsClearance $record): bool => filled($record->broker?->contact_phone_e164) && $record->status->isOpen())
            ->url(fn (CustomsClearance $record): string => WhatsApp::to((string) $record->broker?->contact_phone_e164, __('customs.actions.message', [
                'tracking' => $record->shipment->tracking_no, 'plate' => (string) $record->shipment->plate, 'border' => $record->border->name, 'url' => url("/ar/account/{$record->broker?->code}/clearances/{$record->public_id}"),
            ], 'ar')))->openUrlInNewTab();
    }

    private static function askDriver(): Action
    {
        return self::button('ask_driver', Heroicon::OutlinedBellAlert)->requiresConfirmation()->modalDescription(__('customs.hints.ask_driver'))
            ->visible(fn (CustomsClearance $record): bool => $record->status->isOpen() && AskDriver::canGive(new Pack($record)))
            ->action(function (CustomsClearance $record, AskDriver $ask): void {
                $ask($record);
                Notification::make()->title(__('customs.actions.asked'))->success()->send();
            });
    }

    /** For a wrong crossing, or a truck that goes another way. Until then a broker sees the driver's papers. */
    private static function cancel(): Action
    {
        return self::button('cancel', Heroicon::OutlinedNoSymbol, 'danger')->requiresConfirmation()->modalDescription(__('customs.hints.cancel'))
            ->visible(fn (CustomsClearance $record): bool => in_array(ClearanceStatus::Cancelled, $record->status->next(), true))
            ->action(fn (CustomsClearance $record, MoveClearance $move) => Attempt::run(fn () => $move->cancel($record, ViewLoad::by()), __('customs.actions.done')));
    }

    private static function button(string $name, Heroicon $icon, string $color = 'gray'): Action
    {
        return Action::make($name)->label(__("customs.actions.{$name}"))->icon($icon)->color($color)->authorize('update')
            ->after(fn (CustomsClearance $record) => $record->refresh()->load(CustomsClearanceResource::relations()));
    }

    private static function declarationNo(): TextInput
    {
        return TextInput::make('declaration_no')->label(__('customs.fields.declaration_no'))->maxLength(60)->extraInputAttributes(['dir' => 'ltr']);
    }

    private static function text(string $name): Textarea
    {
        return Textarea::make($name)->label(__("customs.fields.{$name}"))->required()->rows(3)->maxLength(400);
    }

    private static function usd(string $name): TextInput
    {
        return TextInput::make($name)->label(__("customs.fields.{$name}"))->numeric()->step(0.01)->minValue(0)->maxValue(100000)->extraInputAttributes(['dir' => 'ltr']);
    }

    /** @return numeric-string|null */
    private static function amount(mixed $typed): ?string
    {
        return is_numeric($typed) ? bcadd((string) $typed, '0', 2) : null;
    }
}
