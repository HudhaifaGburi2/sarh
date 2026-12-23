<?php

namespace App\Filament\Pages;

use App\Filament\Support\PhoneInput;
use App\Settings\BotSettings;
use App\Support\Phone;
use BackedEnum;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Settings › WhatsApp bot: where drivers who want a person are sent, and how new loads are told. */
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
                PhoneInput::make('support_phone_e164')->label(__('bot.admin.support_phone'))->helperText(__('bot.admin.support_phone_hint'))->maxLength(20)
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if (filled($value) && Phone::e164((string) $value) === Phone::e164($get('bot_phone_e164'))) {
                            $fail(__('bot.admin.same_phone'));
                        }
                    }),
                TextInput::make('support_hours')->label(__('bot.admin.support_hours'))->helperText(__('bot.admin.support_hours_hint'))->maxLength(120),
            ]),
            Section::make(__('bot.admin.loads'))->columns(2)->columnSpanFull()->schema([
                PhoneInput::make('bot_phone_e164')->label(__('bot.admin.bot_phone'))->helperText(__('bot.admin.bot_phone_hint'))->maxLength(20),
                Toggle::make('announce')->label(__('bot.admin.announce'))->helperText(__('bot.admin.announce_hint'))->inline(false),
                TextInput::make('announce_after_hours')->label(__('bot.admin.announce_after'))->helperText(__('bot.admin.announce_after_hint'))->integer()->minValue(1)->maxValue(72)->required(),
                TextInput::make('announce_per_place')->label(__('bot.admin.announce_per_place'))->integer()->minValue(1)->maxValue(100)->required(),
                TextInput::make('announce_monthly_limit')->label(__('bot.admin.announce_limit'))
                    ->helperText(__('bot.admin.announce_limit_hint', ['usd' => config('sarh.whatsapp.prices.marketing') * 1000]))->integer()->minValue(0)->maxValue(100000)->required(),
            ]),
            Section::make(__('bot.admin.merchants'))->columnSpanFull()->schema([
                Toggle::make('merchant_news')->label(__('bot.admin.merchant_news'))->helperText(__('bot.admin.merchant_news_hint', ['usd' => config('sarh.whatsapp.prices.utility')])),
            ]),
        ]);
    }
}
