<?php

namespace App\Filament\Resources\WhatsAppChats\Pages;

use App\Filament\Resources\WhatsAppChats\WhatsAppChatResource;
use App\Filament\Resources\WhatsAppChats\Widgets\WhatsAppMonth;
use Filament\Resources\Pages\ListRecords;

class ListWhatsAppChats extends ListRecords
{
    protected static string $resource = WhatsAppChatResource::class;

    protected function getHeaderWidgets(): array
    {
        return [WhatsAppMonth::class];
    }
}
