<?php

namespace App\Filament\Resources\FactoryAccounts\RelationManagers;

use App\Filament\Support\FactoryPayActions;
use App\Models\FactoryPayment;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Every payment to this factory; voided ones stay with their reason. */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('factory_pay.payments');
    }

    public function table(Table $table): Table
    {
        return $table->modelLabel(__('pay.fields.payment'))->modifyQueryUsing(fn (Builder $query): Builder => $query->with('creator'))
            ->defaultSort(fn (Builder $query): Builder => $query->latest('paid_on')->latest('id'))
            ->columns([
                TextColumn::make('paid_on')->label(__('pay.fields.paid_on'))->date('Y-m-d'),
                TextColumn::make('amount')->label(__('pay.fields.amount'))->state(fn (FactoryPayment $record): string => Money::text($record->amount, 'USD'))->weight('semibold')->color(fn (FactoryPayment $record): ?string => $record->isVoid() ? 'gray' : null),
                TextColumn::make('method')->label(__('pay.fields.method'))->description(fn (FactoryPayment $record): ?string => $record->reference),
                TextColumn::make('note')->label(__('pay.fields.note'))->limit(60)->placeholder('—'),
                TextColumn::make('creator.name')->label(__('pay.fields.by')),
                TextColumn::make('voided_at')->label(__('pay.fields.state'))->badge()->state(fn (FactoryPayment $record): string => $record->isVoid() ? __('pay.fields.voided') : __('pay.state.paid'))
                    ->color(fn (FactoryPayment $record): string => $record->isVoid() ? 'danger' : 'success')->tooltip(fn (FactoryPayment $record): ?string => $record->void_reason),
            ])
            ->recordActions([FactoryPayActions::void()->after(fn () => $this->dispatch('$refresh')->to($this->getPageClass()))]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
