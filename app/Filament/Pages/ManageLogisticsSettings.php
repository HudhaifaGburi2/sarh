<?php

namespace App\Filament\Pages;

use App\Settings\LogisticsSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Settings › Loads and trips: how long things wait and when a cancellation is late. */
class ManageLogisticsSettings extends SettingsPage
{
    protected static string $settings = LogisticsSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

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
        return __('loads.settings.title');
    }

    public function getTitle(): string
    {
        return __('loads.settings.title');
    }

    public function getSavedNotificationTitle(): string
    {
        return __('loads.settings.saved');
    }

    public function form(Schema $schema): Schema
    {
        $number = fn (string $name, int $min, int $max): TextInput => TextInput::make($name)->label(__("loads.settings.{$name}"))->integer()->minValue($min)->maxValue($max)->required();

        return $schema->components([
            Section::make(__('loads.settings.loads'))->columns(2)->columnSpanFull()->schema([
                $number('offer_minutes', 5, 1440)->helperText(__('loads.settings.offer_minutes_hint')),
                $number('late_cancel_hours', 0, 240),
                $number('show_full_hours', 0, 720)->helperText(__('loads.settings.show_full_hours_hint')),
            ]),
            Section::make(__('loads.settings.trips'))->columns(2)->columnSpanFull()->schema([
                $number('weight_far_percent', 1, 100)->helperText(__('loads.settings.weight_far_percent_hint')),
                TextInput::make('shortage_percent')->label(__('loads.settings.shortage_percent'))->helperText(__('loads.settings.shortage_percent_hint'))
                    ->numeric()->step(0.01)->minValue(0)->maxValue(20)->required(),
                $number('silent_hours', 2, 240)->helperText(__('loads.settings.silent_hours_hint')),
            ]),
        ]);
    }
}
