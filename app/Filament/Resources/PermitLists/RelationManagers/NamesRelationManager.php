<?php

namespace App\Filament\Resources\PermitLists\RelationManagers;

use App\Drivers\DriverSheet;
use App\Enums\PermitStatus;
use App\Filament\Support\Attempt;
use App\Filament\Support\DriverSheetActions;
use App\Models\PermitList;
use App\Models\PermitName;
use App\Permits\AddNames;
use App\Permits\RunPermit;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/** Everyone in a برقية, with what is missing before the factory or the driver runs into it. */
class NamesRelationManager extends RelationManager
{
    protected static string $relationship = 'names';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('permits.fields.names');
    }

    #[On('names-changed')]
    public function reload(): void
    {
        $this->getOwnerRecord()->refresh();
    }

    public function table(Table $table): Table
    {
        $may = fn (): bool => auth()->user()?->can('update', $this->list()) ?? false;

        return $table
            ->recordTitleAttribute('full_name')->defaultSort('id')
            ->columns([
                TextColumn::make('full_name')->label(__('permits.fields.full_name'))->searchable()->sortable()->weight('medium'),
                TextColumn::make('plate')->label(__('permits.fields.plate'))->searchable()->placeholder('—'),
                TextColumn::make('missing')->label(__('permits.fields.problem'))->state(self::problem(...))->color('danger')->wrap()->placeholder('—'),
                TextColumn::make('refused_at')->label(__('permits.fields.refused'))->badge()->state(fn (PermitName $record): string => __($record->refused_at ? 'permits.refused' : 'permits.allowed'))
                    ->color(fn (PermitName $record): string => $record->refused_at ? 'danger' : 'success'),
            ])
            ->recordActions([
                Action::make('correct')->label(__('permits.actions.correct'))->icon(Heroicon::OutlinedPencilSquare)->modalWidth('3xl')
                    ->visible(fn (): bool => $may() && DriverSheetActions::may() && $this->list()->shownStatus() !== PermitStatus::Ended)
                    ->mountUsing(function (PermitName $record, mixed $form): void {
                        activity('permits')->performedOn($record->list)->causedBy(auth()->user())->withProperties(['name' => $record->id])->event('viewed_private')->log('viewed_private');
                        $form->fill($record->details);
                    })
                    ->schema(array_map(fn (string $row): TextInput => TextInput::make($row)->label(fn (): string => DriverSheet::columns()[$row])->maxLength(190)->required($row === 'full_name'), DriverSheet::FORM))
                    ->action(fn (PermitName $record, array $data, AddNames $names) => Attempt::run(fn () => $names->correct($record, $data), __('permits.actions.done'))),
                ActionGroup::make([
                    Action::make('refuse')->label(fn (PermitName $record): string => __('permits.actions.'.($record->refused_at ? 'allow' : 'refuse')))->icon(Heroicon::OutlinedNoSymbol)
                        ->visible(fn (): bool => $may() && in_array($this->list()->status, [PermitStatus::Sent, PermitStatus::Approved], true))
                        ->action(fn (PermitName $record, RunPermit $run) => $run->refuseName($record, $record->refused_at === null)),
                    Action::make('remove')->label(__('permits.actions.remove'))->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()
                        ->visible(fn (): bool => $may() && $this->list()->status === PermitStatus::Draft)
                        ->action(fn (PermitName $record) => $record->delete()),
                ]),
            ]);
    }

    private function list(): PermitList
    {
        /** @var PermitList */
        return $this->getOwnerRecord();
    }

    private static function problem(PermitName $name): ?string
    {
        $names = fn (array $rows): string => implode(Locales::listSeparator(app()->getLocale()), array_map(fn (string $row): string => __("driver_sheet.columns.{$row}"), $rows));

        return match (true) {
            $name->problem !== null && str_contains($name->problem, ':') => __('permits.problem.rows', ['names' => $names(explode(',', explode(':', $name->problem)[1]))]),
            $name->problem !== null => __("permits.problem.{$name->problem}"),
            ($gaps = $name->gaps()) !== [] => __('permits.gaps', ['names' => $names($gaps)]),
            default => null,
        };
    }
}
