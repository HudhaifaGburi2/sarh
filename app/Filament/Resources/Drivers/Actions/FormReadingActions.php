<?php

namespace App\Filament\Resources\Drivers\Actions;

use App\Drivers\DriverLocked;
use App\Drivers\HomeCountry;
use App\Drivers\Reading\DriverPapers;
use App\Enums\DriverDocument;
use App\Enums\Governorate;
use App\Enums\ReadingStatus;
use App\Enums\TruckBody;
use App\Models\Driver;
use App\Models\DriverReading;
use App\Models\User;
use App\Support\Countries;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** استمارة السائق on the driver's page: compare what was read with its photo and fill the file, or read it again. */
final class FormReadingActions
{
    private const FORM = DriverDocument::DriverForm;

    /** @return list<Action> */
    public static function all(): array
    {
        return [self::check(), self::again()];
    }

    public static function reading(Driver $driver): ?DriverReading
    {
        return $driver->readings->firstWhere('document', self::FORM);
    }

    private static function check(): Action
    {
        return Action::make('checkForm')->label(__('logistics.reading.check'))->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('success')
            ->authorize(fn (Driver $record): bool => self::isAllowed($record))
            ->visible(fn (Driver $record): bool => $record->status->isEditable() && self::reading($record)?->status === ReadingStatus::Check)
            ->modalWidth('7xl')->modalDescription(__('logistics.reading.check_hint'))->modalSubmitActionLabel(__('logistics.reading.save'))
            ->mountUsing(function (Driver $record, Schema $schema): void {
                activity('drivers')->performedOn($record)->causedBy(auth()->user())->event('viewed_private')->log('viewed_private');
                $schema->fill([
                    'country' => $record->country_iso3,
                    'body' => ($record->vehicle->body ?? TruckBody::Tank)->value,
                    'rows' => self::reading($record)->values ?? [],
                ]);
            })
            ->schema(fn (Driver $record): array => [Grid::make(['default' => 1, 'lg' => 2])->schema([
                View::make('filament.drivers.form-photo')->viewData(['photo' => route('filament.admin.driver-document', [$record, self::FORM])]),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    Select::make('country')->label(__('logistics.fields.home_country'))->required()->selectablePlaceholder(false)->native(false)->live()
                        ->options(array_combine(HomeCountry::ALL, array_map(Countries::name(...), HomeCountry::ALL))),
                    Select::make('body')->label(__('logistics.fields.body'))->options(TruckBody::class)->required()->selectablePlaceholder(false)->native(false)
                        ->visible(fn (Get $get): bool => $get('country') === HomeCountry::IRAQ),
                    ...self::rows($record),
                ]),
            ])])
            ->action(function (Driver $record, array $data, Schema $schema, DriverPapers $papers): void {
                /** @var User $staff */
                $staff = auth()->user();
                $body = $data['body'] ?? null;
                $rows = array_map(fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $data['rows']);

                try {
                    $papers->confirmByStaff($record, $staff, $data['country'], $body instanceof TruckBody ? $body : TruckBody::tryFrom((string) $body), $rows);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(Arr::mapWithKeys($e->errors(), fn (array $messages, string $field): array => ["{$schema->getStatePath()}.rows.{$field}" => $messages]));
                } catch (DriverLocked $e) {
                    // The driver confirmed it on their phone in the meantime.
                    Notification::make()->title($e->getMessage())->danger()->send();

                    throw new Halt;
                }

                $record->refresh();
                Notification::make()->title(__('logistics.reading.saved'))->success()->send();
            });
    }

    /** @return list<Component> */
    private static function rows(Driver $driver): array
    {
        $reading = self::reading($driver);

        return array_map(function (array $row): Component {
            $name = $row['name'];
            $label = __('logistics.fields.'.($name === 'phone' ? 'form_phone' : $name));
            $input = $name === 'governorate'
                ? Select::make("rows.{$name}")->options(Governorate::class)->searchable()->visible(fn (Get $get): bool => $get('country') === HomeCountry::IRAQ)
                : TextInput::make("rows.{$name}")->maxLength(300)->autocomplete(false)->extraInputAttributes(['dir' => 'auto']);

            return $input->label($label)->hint($row['problem'])->hintColor('warning')
                ->hintIcon($row['problem'] === null ? null : Heroicon::OutlinedExclamationTriangle);
        }, $reading?->status === ReadingStatus::Check ? app(DriverPapers::class)->fields($driver, $reading) : []);
    }

    private static function again(): Action
    {
        return Action::make('readForm')->label(__('logistics.reading.again'))->icon(Heroicon::OutlinedArrowPath)->color('gray')
            ->authorize(fn (Driver $record): bool => self::isAllowed($record))
            ->visible(function (Driver $record): bool {
                $reading = self::reading($record);

                return $record->status->isEditable() && $record->reading_consent_at !== null && $record->document(self::FORM) !== null
                    && ($reading === null || $reading->isStuck() || $reading->status === ReadingStatus::Failed);
            })
            ->action(function (Driver $record, DriverPapers $papers): void {
                $papers->request($record, self::FORM);
                $record->refresh();
            });
    }

    private static function isAllowed(Driver $driver): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('update', $driver) && $user->can('viewPrivate', $driver);
    }
}
