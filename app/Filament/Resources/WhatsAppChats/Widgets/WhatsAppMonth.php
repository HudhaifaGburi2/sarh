<?php

namespace App\Filament\Resources\WhatsAppChats\Widgets;

use App\Filament\Resources\WhatsAppChats\WhatsAppChatResource;
use App\WhatsApp\Costs;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

/** This month's messages and what they cost. */
class WhatsAppMonth extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return WhatsAppChatResource::canViewAny();
    }

    protected function getStats(): array
    {
        $month = Costs::month();

        return [
            Stat::make(__('bot.admin.month_sent'), Number::format($month['sent']))->icon(Heroicon::OutlinedPaperAirplane)
                ->description(__('bot.admin.delivered', ['count' => Number::format($month['delivered'])])),
            Stat::make(__('bot.admin.month_cost'), '$'.number_format($month['usd'], 2))->icon(Heroicon::OutlinedBanknotes)
                ->description(__('bot.admin.cost_hint', ['free' => Number::format((int) config('sarh.whatsapp.free_replies'))])),
            Stat::make(__('bot.admin.month_failed'), Number::format($month['failed']))->icon(Heroicon::OutlinedExclamationTriangle)
                ->description(__('bot.admin.failed_hint'))->color($month['failed'] > 0 ? 'warning' : 'gray'),
        ];
    }
}
