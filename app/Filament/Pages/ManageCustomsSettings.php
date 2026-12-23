<?php

namespace App\Filament\Pages;

use App\Enums\CustomsPaperKind;
use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Settings\CustomsSettings;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Settings › Customs: the papers each truck needs, who clears it, and what it cost before (ADR 0018). */
class ManageCustomsSettings extends SettingsPage
{
    protected static string $settings = CustomsSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?int $navigationSort = 93;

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
        return __('customs.settings.title');
    }

    public function getTitle(): string
    {
        return __('customs.settings.title');
    }

    public function getSavedNotificationTitle(): string
    {
        return __('customs.settings.saved');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                CheckboxList::make('papers')->label(__('customs.settings.papers'))->helperText(__('customs.settings.papers_hint'))->columns(2)->columnSpanFull()
                    ->options(collect(CustomsPaperKind::askable())->mapWithKeys(fn (CustomsPaperKind $kind): array => [$kind->value => $kind->label()])->all()),
                TextInput::make('usual_usd')->label(__('customs.settings.usual_usd'))->helperText(__('customs.settings.usual_usd_hint'))
                    ->numeric()->step(0.01)->minValue(0)->maxValue(100000)->extraInputAttributes(['dir' => 'ltr']),
                Select::make('broker_id')->label(__('customs.settings.broker'))->helperText(__('customs.settings.broker_hint'))->placeholder(__('customs.fields.ourselves'))->native(false)
                    ->options(fn (): array => Organization::query()->approved(OrganizationType::Broker)->orderBy('name')->pluck('name', 'id')->all()),
            ]),
        ]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['papers'] = array_values($data['papers'] ?? []);
        $data['usual_usd'] = is_numeric($data['usual_usd']) ? bcadd((string) $data['usual_usd'], '0', 2) : null;
        $data['broker_id'] = $data['broker_id'] ? (int) $data['broker_id'] : null;

        return $data;
    }
}
