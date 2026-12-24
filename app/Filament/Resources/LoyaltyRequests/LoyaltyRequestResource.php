<?php

namespace App\Filament\Resources\LoyaltyRequests;

use App\Enums\RewardStatus;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Resources\LoyaltyRequests\Pages\ListLoyaltyRequests;
use App\Filament\Support\Attempt;
use App\Loyalty\SettleReward;
use App\Models\LoyaltyRequest;
use App\Models\User;
use App\Support\Money;
use App\Support\Origin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The rewards drivers chose: approve, hand over, or refuse (App\Loyalty\SettleReward). */
class LoyaltyRequestResource extends Resource
{
    protected static ?string $model = LoyaltyRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = 1;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('loyalty.resources.request.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loyalty.resources.request.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('loyalty.nav');
    }

    /** Drivers waiting for our answer. */
    public static function getNavigationBadge(): ?string
    {
        $count = static::canViewAny() ? LoyaltyRequest::query()->where('status', RewardStatus::Requested)->count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['driver', 'reward', 'handler']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('driver.full_name')->label(__('loyalty.fields.driver'))->searchable()->weight('medium')
                    ->url(fn (LoyaltyRequest $record): string => DriverResource::getUrl('view', ['record' => $record->driver])),
                TextColumn::make('reward')->label(__('loyalty.fields.reward'))->state(fn (LoyaltyRequest $record): string => $record->reward->name()),
                TextColumn::make('points')->label(__('loyalty.fields.points'))->numeric(locale: 'en')->alignEnd(),
                TextColumn::make('cost_usd')->label(__('loyalty.fields.cost'))->formatStateUsing(fn (string $state): string => Money::text($state, 'USD'))->alignEnd()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('status')->label(__('loyalty.fields.status'))->badge()->description(fn (LoyaltyRequest $record): ?string => $record->note),
                TextColumn::make('created_at')->label(__('loyalty.fields.asked_at'))->since()->dateTimeTooltip('Y-m-d H:i', (string) config('sarh.display_timezone'))->sortable(),
                TextColumn::make('handler.name')->label(__('loyalty.fields.handled_by'))->placeholder('—')->toggleable(),
            ])
            ->recordActions([
                self::settle('approve', Heroicon::OutlinedCheck, 'success', 'approved', [RewardStatus::Requested]),
                self::settle('give', Heroicon::OutlinedGift, 'primary', 'given', [RewardStatus::Approved]),
                self::settle('refuse', Heroicon::OutlinedXMark, 'danger', 'refused', RewardStatus::open(), true),
            ]);
    }

    /** @param list<RewardStatus> $from */
    private static function settle(string $name, Heroicon $icon, string $color, string $done, array $from, bool $needsReason = false): Action
    {
        return Action::make($name)->label(__("loyalty.actions.{$name}"))->icon($icon)->color($color)->authorize('update')
            ->modalHeading(__("loyalty.actions.{$name}"))->modalDescription(__("loyalty.hints.{$name}"))->modalWidth('md')
            ->schema([Textarea::make('note')->label(__($needsReason ? 'loyalty.fields.reason' : 'loyalty.fields.note'))->rows(2)->maxLength(250)->required($needsReason)])
            // Once its form is open it stays, so that a request settled meanwhile is refused aloud instead of vanishing.
            ->visible(fn (LoyaltyRequest $record, ListRecords $livewire): bool => in_array($record->status, $from, true)
                || collect($livewire->mountedActions)->contains(fn (array $open): bool => $open['name'] === $name && (string) ($open['context']['recordKey'] ?? '') === (string) $record->id))
            ->after(fn (ListRecords $livewire) => $livewire->dispatch('reward-settled'))
            ->action(function (LoyaltyRequest $record, array $data, SettleReward $settle) use ($name, $done): void {
                /** @var User $staff */
                $staff = auth()->user();
                $by = Origin::staff($staff);

                Attempt::run(fn (): LoyaltyRequest => match ($name) {
                    'approve' => $settle->approve($record, $by, $data['note'] ?? null),
                    'give' => $settle->give($record, $by, $data['note'] ?? null),
                    default => $settle->refuse($record, $by, (string) $data['note']),
                }, __("loyalty.actions.{$done}"));
            });
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListLoyaltyRequests::route('/')];
    }
}
