<?php

namespace App\Listeners;

use App\Events\QuoteRequested;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Puts each new quotation request in the admin's notification tray for owners, admins and sales. */
class NotifyStaff implements ShouldQueue
{
    public const ROLES = ['owner', 'admin', 'sales'];

    public function handle(QuoteRequested $event): void
    {
        $quote = $event->quote;
        $staff = User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', self::ROLES))->get();

        if ($staff->isEmpty()) {
            return;
        }

        Notification::make()
            // Filament reads both as HTML, and anyone can write to us.
            ->title(e("{$quote->reference}: {$quote->company}"))
            ->body(e(implode(' · ', array_filter([$quote->productName(), $quote->quantityLabel('ar'), $quote->countryName('ar')]))))
            ->icon('heroicon-o-inbox-arrow-down')
            ->iconColor('warning')
            ->actions([
                Action::make('view')
                    ->label(__('quote.admin.open', [], 'ar'))
                    ->url(QuoteRequestResource::getUrl('view', ['record' => $quote], panel: 'admin'))
                    ->markAsRead(),
            ])
            ->sendToDatabase($staff);
    }
}
