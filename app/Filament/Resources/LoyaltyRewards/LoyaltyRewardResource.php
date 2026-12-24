<?php

namespace App\Filament\Resources\LoyaltyRewards;

use App\Enums\RewardKind;
use App\Filament\Resources\LoyaltyRewards\Pages\ManageLoyaltyRewards;
use App\Models\LoyaltyReward;
use App\Settings\LoyaltySettings;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Arr;

/** What drivers can choose for their points. A deleted reward stays on the requests that chose it. */
class LoyaltyRewardResource extends Resource
{
    protected static ?string $model = LoyaltyReward::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 2;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name_ar';

    public static function getModelLabel(): string
    {
        return __('loyalty.resources.reward.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loyalty.resources.reward.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('loyalty.nav');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name_ar')->label(__('loyalty.fields.name_ar'))->required()->maxLength(120),
            TextInput::make('name_en')->label(__('loyalty.fields.name_en'))->maxLength(120)->extraInputAttributes(['dir' => 'ltr']),
            Select::make('kind')->label(__('loyalty.fields.kind'))->options(RewardKind::class)->required()->native(false),
            TextInput::make('stock')->label(__('loyalty.fields.stock'))->helperText(__('loyalty.hints.stock'))->integer()->minValue(0)->maxValue(100000),
            Hidden::make('stock_seen')->hiddenOn('create')->afterStateHydrated(fn (Hidden $component, ?LoyaltyReward $record) => $component->state($record?->stock)),
            TextInput::make('points')->label(__('loyalty.fields.points'))->integer()->minValue(1)->maxValue(1000000)->required()->live(onBlur: true)
                ->helperText(fn (Get $get): ?string => is_numeric($get('points')) ? __('loyalty.hints.worth', ['value' => self::worth((int) $get('points'))]) : null),
            TextInput::make('cost_usd')->label(__('loyalty.fields.cost'))->helperText(__('loyalty.hints.cost'))->suffix('USD')->numeric()->step(0.01)->minValue(0)->maxValue(100000)->required(),
            Toggle::make('is_active')->label(__('loyalty.fields.is_active'))->default(true)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('points')
            ->columns([
                TextColumn::make('name_ar')->label(__('loyalty.fields.reward'))->state(fn (LoyaltyReward $record): string => $record->name())->searchable(['name_ar', 'name_en'])->weight('medium'),
                TextColumn::make('kind')->label(__('loyalty.fields.kind'))->badge()->color('gray'),
                TextColumn::make('points')->label(__('loyalty.fields.points'))->numeric(locale: 'en')->sortable()->alignEnd()
                    ->description(fn (LoyaltyReward $record): string => self::worth($record->points)),
                TextColumn::make('cost_usd')->label(__('loyalty.fields.cost'))->formatStateUsing(fn (string $state): string => Money::text($state, 'USD'))->alignEnd()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('stock')->label(__('loyalty.fields.stock'))->placeholder(__('loyalty.fields.unlimited'))->alignEnd()
                    ->color(fn (?int $state): ?string => $state === 0 ? 'danger' : null),
                TextColumn::make('requests_count')->label(__('loyalty.fields.chosen'))->counts('requests')->alignEnd(),
                IconColumn::make('is_active')->label(__('loyalty.fields.is_active'))->boolean(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([EditAction::make()->mutateDataUsing(self::keepStock(...)), DeleteAction::make(), RestoreAction::make()]);
    }

    /**
     * Drivers may choose it while the form is open: a number nobody touched is not written over theirs.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function keepStock(array $data): array
    {
        return Arr::except($data, (string) $data['stock'] === (string) $data['stock_seen'] ? ['stock', 'stock_seen'] : ['stock_seen']);
    }

    /** What that many points are worth, as the owner set it. */
    public static function worth(int $points): string
    {
        return Money::text(bcmul((string) $points, app(LoyaltySettings::class)->point_usd, 2), 'USD');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyRewards::route('/')];
    }
}
