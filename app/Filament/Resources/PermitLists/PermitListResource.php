<?php

namespace App\Filament\Resources\PermitLists;

use App\Enums\Axis;
use App\Enums\OrganizationType;
use App\Enums\PermitStatus;
use App\Enums\SiteType;
use App\Filament\Resources\PermitLists\Pages\CreatePermitList;
use App\Filament\Resources\PermitLists\Pages\EditPermitList;
use App\Filament\Resources\PermitLists\Pages\ListPermitLists;
use App\Filament\Resources\PermitLists\Pages\ViewPermitList;
use App\Filament\Resources\PermitLists\RelationManagers\NamesRelationManager;
use App\Filament\Support\LogisticsFields;
use App\Models\PermitList;
use App\Permits\RunPermit;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** البرقيات: the drivers of each trader for each axis, for the factory's security permit (ADR 0030). */
class PermitListResource extends Resource
{
    protected static ?string $model = PermitList::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 4;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getModelLabel(): string
    {
        return __('permits.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('permits.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    /** Once the factory has it, whose list it is does not change. */
    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record instanceof PermitList && $record->status === PermitStatus::Draft;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('merchant_id')->label(__('permits.fields.merchant'))->placeholder(__('permits.ours'))->helperText(__('permits.hints.merchant'))->searchable()->preload()
                ->relationship('merchant', 'name', fn (Builder $query) => $query->where('type', OrganizationType::Merchant)),
            LogisticsFields::site('loading_site_id', __('permits.fields.site'), type: SiteType::Manufacturer)->required(),
            Select::make('axis')->label(__('permits.fields.axis'))->helperText(__('permits.hints.axis_one'))->options(Axis::class)->required(),
            self::file()->visibleOn('create'),
            Textarea::make('notes')->label(__('permits.fields.notes'))->rows(2)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    /** Read once and not kept: it is full of ID numbers. */
    public static function file(): FileUpload
    {
        return FileUpload::make('file')->label(__('permits.fields.file'))->helperText(__('permits.hints.file'))->maxSize(10240)->storeFiles(false)->preventFilePathTampering();
    }

    public static function endsOn(): DatePicker
    {
        return DatePicker::make('ends_on')->label(__('permits.fields.ends_on'))->helperText(__('permits.hints.ends_on'))->required()->default(fn (): string => RunPermit::usualEnd())
            ->rule('after_or_equal:today');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['merchant', 'loadingSite'])->withCount('names'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reference')->label(__('permits.fields.reference'))->searchable()->fontFamily('mono')->weight('medium'),
                TextColumn::make('merchant.name')->label(__('permits.fields.merchant'))->searchable()->placeholder(__('permits.ours')),
                TextColumn::make('axis')->label(__('permits.fields.axis'))->badge()->color('info'),
                TextColumn::make('loadingSite.name')->label(__('permits.fields.site'))->searchable(),
                TextColumn::make('names_count')->label(__('permits.fields.names'))->alignEnd()->sortable(),
                TextColumn::make('status')->label(__('permits.fields.status'))->badge()->state(fn (PermitList $record): PermitStatus => $record->shownStatus()),
                TextColumn::make('ends_on')->label(__('permits.fields.ends_on'))->date('Y-m-d')->sortable()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('axis')->label(__('permits.fields.axis'))->options(Axis::class),
                SelectFilter::make('status')->label(__('permits.fields.status'))->options(PermitStatus::class),
                SelectFilter::make('merchant_id')->label(__('permits.fields.merchant'))->relationship('merchant', 'name', fn (Builder $query) => $query->where('type', OrganizationType::Merchant))->searchable()->preload(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');
        $entry = fn (string $name, ?string $label = null): TextEntry => TextEntry::make($name)->label(__('permits.fields.'.($label ?? $name)))->placeholder('—');

        return $schema->components([
            Section::make()->columns(['default' => 2, 'lg' => 4])->columnSpanFull()->schema([
                $entry('merchant.name', 'merchant')->placeholder(__('permits.ours'))->weight('semibold'),
                $entry('axis')->badge()->color('info'),
                $entry('loadingSite.name', 'site'),
                $entry('status')->badge()->state(fn (PermitList $record): PermitStatus => $record->shownStatus()),
                $entry('names')->state(fn (PermitList $record): int => $record->names()->count()),
                $entry('sent_at')->dateTime('Y-m-d H:i', $tz),
                $entry('approved_at')->dateTime('Y-m-d H:i', $tz),
                $entry('ends_on')->date('Y-m-d'),
                $entry('notes')->columnSpanFull()->hidden(fn (PermitList $record): bool => blank($record->notes)),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [NamesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPermitLists::route('/'), 'create' => CreatePermitList::route('/create'),
            'view' => ViewPermitList::route('/{record}'), 'edit' => EditPermitList::route('/{record}/edit'),
        ];
    }
}
