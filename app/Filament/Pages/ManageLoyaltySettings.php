<?php

namespace App\Filament\Pages;

use App\Enums\PointReason;
use App\Settings\LoyaltySettings;
use BackedEnum;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Loyalty › Program: opens it to drivers, and sets the points, levels and Eid days (ADR 0017). */
class ManageLoyaltySettings extends SettingsPage
{
    protected static string $settings = LoyaltySettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function getNavigationGroup(): string
    {
        return __('loyalty.nav');
    }

    public static function getNavigationLabel(): string
    {
        return __('loyalty.settings.title');
    }

    public function getTitle(): string
    {
        return __('loyalty.settings.title');
    }

    public function getSavedNotificationTitle(): string
    {
        return __('loyalty.settings.saved');
    }

    public function form(Schema $schema): Schema
    {
        $text = fn (string $name, int $max = 60): TextInput => TextInput::make($name)->label(__("loyalty.settings.{$name}"))->maxLength($max);
        $number = fn (string $name, int $max): TextInput => TextInput::make($name)->integer()->minValue(0)->maxValue($max)->required();

        return $schema->components([
            Section::make(__('loyalty.settings.program'))->columns(2)->columnSpanFull()->schema([
                Toggle::make('is_open')->label(__('loyalty.settings.is_open'))->helperText(__('loyalty.settings.is_open_hint'))->columnSpanFull(),
                $text('name_ar')->required(),
                $text('name_en')->required()->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('point_usd')->label(__('loyalty.settings.point_usd'))->helperText(__('loyalty.settings.point_usd_hint'))->numeric()->step(0.01)->minValue(0)->maxValue(100)->required(),
                Toggle::make('early_access')->label(__('loyalty.settings.early_access'))->helperText(__('loyalty.settings.early_access_hint'))->inline(false),
            ]),
            Section::make(__('loyalty.settings.points'))->description(__('loyalty.settings.points_hint'))->columns(2)->columnSpanFull()->schema(array_map(
                fn (PointReason $reason): TextInput => $number("points.{$reason->value}", 10000)->label(__("loyalty.how.{$reason->value}")),
                PointReason::earned(),
            )),
            Section::make(__('loyalty.settings.levels'))->description(__('loyalty.settings.levels_hint'))->columnSpanFull()->schema([
                Repeater::make('levels')->label(__('loyalty.settings.levels'))->hiddenLabel()->minItems(1)->maxItems(8)->columns(2)->collapsible()->reorderable(false)->addActionLabel(__('loyalty.settings.add_level'))
                    ->itemLabel(fn (array $state): ?string => ($state[app()->getLocale() === 'ar' ? 'name_ar' : 'name_en'] ?? null) ?: ($state['name_ar'] ?? null))
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (collect((array) $value)->doesntContain(fn (array $level): bool => (string) ($level['trips'] ?? '') === '0')) {
                            $fail(__('loyalty.settings.zero'));
                        }
                    })
                    ->schema([
                        TextInput::make('name_ar')->label(__('loyalty.settings.level_ar'))->required()->maxLength(40),
                        TextInput::make('name_en')->label(__('loyalty.settings.level_en'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr']),
                        $number('trips', 1000)->label(__('loyalty.settings.level_trips'))->distinct(),
                        $number('early_minutes', 1440)->label(__('loyalty.settings.level_early'))->default(0),
                        TextInput::make('gain_ar')->label(__('loyalty.settings.gain_ar'))->maxLength(200),
                        TextInput::make('gain_en')->label(__('loyalty.settings.gain_en'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                    ]),
            ]),
            Section::make(__('loyalty.settings.late'))->description(__('loyalty.settings.late_hint'))->columns(2)->columnSpanFull()->schema([
                $number('late_limit', 100)->label(__('loyalty.settings.late_limit'))->helperText(__('loyalty.settings.late_limit_hint')),
                $number('late_days', 365)->minValue(1)->label(__('loyalty.settings.late_days')),
            ]),
            Section::make(__('loyalty.settings.holidays'))->description(__('loyalty.settings.holidays_hint'))->columnSpanFull()->schema([
                Repeater::make('holidays')->label(__('loyalty.settings.holidays'))->hiddenLabel()->defaultItems(0)->maxItems(20)->columns(3)->reorderable(false)->addActionLabel(__('loyalty.settings.add_holiday'))->schema([
                    TextInput::make('name')->label(__('loyalty.settings.holiday_name'))->required()->maxLength(60),
                    DatePicker::make('from')->label(__('loyalty.settings.holiday_from'))->format('Y-m-d')->required(),
                    DatePicker::make('to')->label(__('loyalty.settings.holiday_to'))->format('Y-m-d')->required()->afterOrEqual('from')->validationMessages(['after_or_equal' => __('loyalty.settings.holiday_order')]),
                ]),
            ]),
        ]);
    }

    /** Numbers as numbers, not as the text of the form. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['point_usd'] = (string) $data['point_usd'];
        [$data['late_limit'], $data['late_days']] = [(int) $data['late_limit'], (int) $data['late_days']];
        $data['points'] = array_map(intval(...), $data['points']);
        $data['levels'] = array_map(fn (array $level): array => [...$level, 'trips' => (int) $level['trips'], 'early_minutes' => (int) $level['early_minutes']], array_values($data['levels']));
        $data['holidays'] = array_values($data['holidays'] ?? []);

        return $data;
    }
}
