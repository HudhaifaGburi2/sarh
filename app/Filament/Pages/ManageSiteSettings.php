<?php

namespace App\Filament\Pages;

use App\Settings\SiteSettings;
use BackedEnum;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Settings › Company: the office (address, hours, map point), the switchboard number, the
 * commercial registration, social profiles, the figures of the stat row and the inspection
 * partners of the logo strip. Rows left empty stay hidden on the site.
 */
class ManageSiteSettings extends SettingsPage
{
    protected static string $settings = SiteSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 91;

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
        return __('pages.settings.title');
    }

    public function getTitle(): string
    {
        return __('pages.settings.title');
    }

    public function form(Schema $schema): Schema
    {
        $pair = fn (string $field, int $max = 190): Grid => Grid::make(['default' => 1, 'md' => 2])->schema([
            TextInput::make("{$field}.ar")->label(__("pages.settings.{$field}").' (العربية)')->required()->maxLength($max)->extraInputAttributes(['dir' => 'rtl']),
            TextInput::make("{$field}.en")->label(__("pages.settings.{$field}").' (English)')->maxLength($max)->extraInputAttributes(['dir' => 'ltr']),
        ]);

        return $schema->components([
            Section::make(__('pages.settings.office'))->columnSpanFull()->schema([
                $pair('office_address'),
                $pair('office_hours'),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    TextInput::make('office_latitude')->label(__('pages.settings.latitude'))->numeric()->required()->minValue(29)->maxValue(37.5)
                        ->extraInputAttributes(['dir' => 'ltr'])->helperText(__('pages.settings.coordinates_hint')),
                    TextInput::make('office_longitude')->label(__('pages.settings.longitude'))->numeric()->required()->minValue(38.5)->maxValue(48.8)
                        ->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('map_url')->label(__('pages.settings.map_url'))->url()->maxLength(500)
                        ->extraInputAttributes(['dir' => 'ltr'])->helperText(__('pages.settings.map_url_hint')),
                ]),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('phone_e164')->label(__('pages.settings.phone'))->tel()->maxLength(20)
                        ->extraInputAttributes(['dir' => 'ltr'])->helperText(__('pages.settings.phone_hint'))
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && self::e164((string) $value) === null) {
                                $fail(__('quote.settings.invalid_number'));
                            }
                        })
                        ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? self::e164($state) : null),
                    TextInput::make('cr_number')->label(__('pages.settings.cr_number'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr']),
                ]),
            ]),
            Section::make(__('pages.settings.social'))->columnSpanFull()->collapsible()->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema(collect(['linkedin', 'x', 'instagram', 'facebook'])->map(
                    fn (string $network) => TextInput::make("social.{$network}")->label(__("pages.settings.networks.{$network}"))
                        ->url()->maxLength(300)->extraInputAttributes(['dir' => 'ltr'])
                )->all()),
            ]),
            Section::make(__('pages.settings.stats'))->description(__('pages.settings.stats_hint'))->columnSpanFull()->collapsible()->schema([
                Repeater::make('stats')->hiddenLabel()->defaultItems(0)->maxItems(4)->reorderableWithButtons()
                    ->addActionLabel(__('pages.settings.add_stat'))
                    ->itemLabel(fn (array $state): ?string => filled($state['value'] ?? null) ? $state['value'].($state['suffix'] ?? '').' · '.($state['label']['ar'] ?? '') : null)
                    ->schema([
                        Grid::make(['default' => 2, 'md' => 4])->schema([
                            TextInput::make('value')->label(__('pages.settings.stat_value'))->required()->numeric()->minValue(0)->extraInputAttributes(['dir' => 'ltr']),
                            TextInput::make('suffix')->label(__('pages.settings.stat_suffix'))->maxLength(6)->placeholder('+')->extraInputAttributes(['dir' => 'ltr']),
                            TextInput::make('label.ar')->label(__('pages.settings.stat_label').' (العربية)')->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                            TextInput::make('label.en')->label(__('pages.settings.stat_label').' (English)')->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                        ]),
                    ]),
            ]),
            Section::make(__('pages.settings.partners'))->description(__('pages.settings.partners_hint'))->columnSpanFull()->collapsible()->schema([
                Repeater::make('partners')->hiddenLabel()->defaultItems(0)->maxItems(12)->reorderableWithButtons()
                    ->addActionLabel(__('pages.settings.add_partner'))
                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 3])->schema([
                            TextInput::make('name')->label(__('pages.settings.partner_name'))->required()->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                            TextInput::make('url')->label(__('pages.settings.partner_url'))->url()->maxLength(300)->extraInputAttributes(['dir' => 'ltr']),
                            FileUpload::make('logo')->label(__('pages.settings.partner_logo'))->disk('public')->directory('partners')->visibility('public')
                                ->image()->acceptedFileTypes(['image/svg+xml', 'image/png', 'image/webp'])->maxSize(512),
                        ]),
                    ]),
            ]),
        ]);
    }

    private static function e164(string $value): ?string
    {
        try {
            $number = new PhoneNumber($value);

            return $number->isValid() ? $number->formatE164() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
