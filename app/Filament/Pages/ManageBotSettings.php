<?php

namespace App\Filament\Pages;

use App\Filament\Support\PhoneInput;
use App\Settings\BotSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Settings › WhatsApp bot: where drivers who want a person are sent. */
class ManageBotSettings extends SettingsPage
{
    protected static string $settings = BotSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $slug = 'bot-settings';

    protected static ?int $navigationSort = 92;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function getNavigationGroup(): string
    {
        return __('quote.settings.nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('bot.admin.title');
    }

    public function getTitle(): string
    {
        return __('bot.admin.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('bot.admin.support'))->columns(2)->columnSpanFull()->schema([
                PhoneInput::make('support_phone_e164')->label(__('bot.admin.support_phone'))->helperText(__('bot.admin.support_phone_hint'))->maxLength(20),
                TextInput::make('support_hours')->label(__('bot.admin.support_hours'))->helperText(__('bot.admin.support_hours_hint'))->maxLength(120),
            ]),
        ]);
    }
}
