<?php

namespace App\Filament\Resources\Drivers\RelationManagers;

use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\Attempt;
use App\Loyalty\CorrectPoints;
use App\Loyalty\Points;
use App\Loyalty\Program;
use App\Models\Driver;
use App\Models\LoyaltyEntry;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A driver's points, line by line. A mistake is put right with a new line and its reason. */
class PointsRelationManager extends RelationManager
{
    protected static string $relationship = 'loyaltyEntries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('loyalty.fields.points');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('loyalty.fields.points'))
            ->description(fn (): string => $this->standing())
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['shipment', 'request.reward', 'invited', 'creator']))
            ->emptyStateHeading(__('loyalty.fields.none'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('loyalty.fields.at'))->dateTime('Y-m-d H:i', (string) config('sarh.display_timezone')),
                TextColumn::make('reason')->label(__('loyalty.fields.reason'))
                    ->description(fn (LoyaltyEntry $record): ?string => $record->note ?? $record->request?->reward->name() ?? $record->invited?->full_name),
                TextColumn::make('points')->label(__('loyalty.fields.points'))->formatStateUsing(fn (int $state): string => sprintf('%+d', $state))
                    ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success')->weight('semibold')->alignEnd()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('shipment.tracking_no')->label(__('loyalty.fields.trip'))->fontFamily('mono')->placeholder('—')
                    ->url(fn (LoyaltyEntry $record): ?string => $record->shipment ? ShipmentResource::getUrl('view', ['record' => $record->shipment]) : null),
                TextColumn::make('creator.name')->label(__('loyalty.fields.by'))->placeholder('—'),
            ])
            ->headerActions([
                Action::make('correct')->label(__('loyalty.actions.correct'))->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize('create', LoyaltyEntry::class)->modalDescription(__('loyalty.hints.correct'))->modalWidth('md')
                    ->schema([
                        TextInput::make('points')->label(__('loyalty.fields.points'))->helperText(__('loyalty.hints.correct_points'))->integer()->minValue(-100000)->maxValue(100000)->notIn([0])->validationMessages(['not_in' => __('loyalty.hints.correct_zero')])->required()->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('note')->label(__('loyalty.fields.reason'))->required()->maxLength(200),
                    ])
                    ->action(function (array $data, CorrectPoints $correct): void {
                        /** @var User $staff */
                        $staff = auth()->user();
                        Attempt::run(fn (): LoyaltyEntry => $correct($this->driver(), (int) $data['points'], $data['note'], $staff), __('loyalty.actions.corrected'));
                    }),
            ]);
    }

    /** "Balance: 45 · Level: Silver · Trips in the last 12 months: 7" */
    private function standing(): string
    {
        $driver = $this->driver();
        $standing = app(Program::class)->standing($driver);

        return implode(' · ', array_filter([
            __('loyalty.fields.balance').': '.Points::of($driver),
            __('loyalty.fields.level').': '.$standing->level->name(),
            __('loyalty.fields.trips').': '.$standing->trips,
            $standing->heldUntil ? __('loyalty.fields.held').' '.$standing->heldUntil->setTimezone((string) config('sarh.display_timezone'))->format('Y-m-d') : null,
            $driver->inviter ? __('loyalty.fields.inviter').': '.$driver->inviter->full_name : null,
        ]));
    }

    private function driver(): Driver
    {
        /** @var Driver */
        return $this->getOwnerRecord();
    }
}
