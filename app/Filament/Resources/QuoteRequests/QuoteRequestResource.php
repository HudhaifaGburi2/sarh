<?php

namespace App\Filament\Resources\QuoteRequests;

use App\Enums\QuoteStatus;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\QuoteRequests\Pages\ListQuoteRequests;
use App\Filament\Resources\QuoteRequests\Pages\QuoteBoard;
use App\Filament\Resources\QuoteRequests\Pages\ViewQuoteRequest;
use App\Filament\Resources\QuoteRequests\RelationManagers\NotesRelationManager;
use App\Filament\Resources\QuoteRequests\RelationManagers\OffersRelationManager;
use App\Filament\Support\QuoteActions;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Support\Countries;
use App\Support\Phone;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Quotation requests from the public site: the table with filters and Excel export, the
 * request page (snapshot, customer, notes, history, reply on WhatsApp) and the board.
 */
class QuoteRequestResource extends Resource
{
    protected static ?string $model = QuoteRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = 10;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getModelLabel(): string
    {
        return __('quote.admin.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('quote.admin.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('quote.admin.nav_group');
    }

    /** New requests waiting for a first contact. */
    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = QuoteRequest::query()->where('status', QuoteStatus::New)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return QuoteStatus::New->getLabel();
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'company', 'customer_name', 'phone_e164', 'email'];
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->label(__('quote.admin.fields.reference'))
                    ->searchable()->sortable()->copyable()->fontFamily('mono')->weight('medium'),
                TextColumn::make('created_at')->label(__('quote.admin.fields.received'))
                    ->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz)->sortable(),
                TextColumn::make('company')->label(__('quote.admin.fields.customer'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereAny(['company', 'customer_name', 'email'], 'like', "%{$search}%")
                        ->orWhere('phone_e164', 'like', Phone::pattern($search)))
                    ->description(fn (QuoteRequest $record): string => $record->customer_name),
                TextColumn::make('product_snapshot')->label(__('quote.admin.fields.product'))
                    ->state(fn (QuoteRequest $record): string => $record->productName() ?: __('quote.admin.widgets.general')),
                TextColumn::make('quantity_mt')->label(__('quote.admin.fields.quantity'))->sortable()->alignEnd()
                    ->formatStateUsing(fn (QuoteRequest $record): string => $record->quantityLabel(app()->getLocale())),
                TextColumn::make('country_iso3')->label(__('quote.admin.fields.country'))
                    ->formatStateUsing(fn (string $state): string => Countries::name($state))
                    ->description(fn (QuoteRequest $record): ?string => $record->destination_port),
                TextColumn::make('status')->label(__('quote.admin.fields.status'))->badge()->sortable(),
                TextColumn::make('assignee.name')->label(__('quote.admin.fields.assignee'))
                    ->placeholder(__('quote.admin.fields.unassigned'))->toggleable(),
                IconColumn::make('whatsapp_opened_at')->label(__('quote.admin.fields.whatsapp_opened'))
                    ->state(fn (QuoteRequest $record): bool => $record->whatsapp_opened_at !== null)
                    ->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // Spam is hidden unless asked for.
                SelectFilter::make('status')->label(__('quote.admin.fields.status'))
                    ->options(QuoteStatus::class)->multiple()
                    ->query(function (Builder $query, array $data): void {
                        $values = array_filter((array) ($data['values'] ?? []));
                        $values === []
                            ? $query->where('status', '!=', QuoteStatus::Spam->value)
                            : $query->whereIn('status', $values);
                    }),
                SelectFilter::make('product_id')->label(__('quote.admin.fields.product'))
                    ->options(fn (): array => Product::withTrashed()->ordered()->get()
                        ->mapWithKeys(fn (Product $product): array => [$product->id => $product->localized('name')->text])->all())
                    ->searchable(),
                SelectFilter::make('country_iso3')->label(__('quote.admin.fields.country'))
                    ->options(fn (): array => collect(QuoteRequest::query()->distinct()->pluck('country_iso3'))
                        ->mapWithKeys(fn (string $code): array => [$code => Countries::name($code)])->sort()->all())
                    ->searchable(),
                SelectFilter::make('assigned_to')->label(__('quote.admin.fields.assignee'))
                    ->options(fn (): array => QuoteActions::salesStaff()),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label(__('quote.admin.fields.from')),
                        DatePicker::make('until')->label(__('quote.admin.fields.until')),
                    ])
                    ->query(function (Builder $query, array $data) use ($tz): void {
                        if (filled($data['from'] ?? null)) {
                            $query->where('created_at', '>=', Carbon::parse($data['from'], $tz)->startOfDay()->utc());
                        }
                        if (filled($data['until'] ?? null)) {
                            $query->where('created_at', '<=', Carbon::parse($data['until'], $tz)->endOfDay()->utc());
                        }
                    })
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['from'] ?? null) ? __('quote.admin.fields.from').' '.$data['from'] : null,
                        filled($data['until'] ?? null) ? __('quote.admin.fields.until').' '.$data['until'] : null,
                    ]))),
            ])
            ->recordActions([
                ViewAction::make(),
                QuoteActions::reply()->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    QuoteActions::statusBulk(),
                    QuoteActions::exportBulk(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
                Group::make([
                    Section::make(__('quote.admin.sections.product'))->columns(['default' => 1, 'sm' => 3])->schema([
                        ImageEntry::make('photo')->hiddenLabel()
                            ->state(fn (QuoteRequest $record): ?string => $record->media ? url($record->media->thumbnailUrl()) : null)
                            ->imageSize(120)->visible(fn (QuoteRequest $record): bool => $record->media !== null),
                        Group::make([
                            TextEntry::make('product_snapshot.name')->label(__('quote.admin.fields.product'))
                                ->state(fn (QuoteRequest $record): string => $record->productName() ?: __('quote.admin.widgets.general'))
                                ->weight('semibold')
                                ->url(fn (QuoteRequest $record): ?string => $record->product && ! $record->product->trashed()
                                    ? ProductResource::getUrl('edit', ['record' => $record->product]) : null),
                            TextEntry::make('product_snapshot.standard')->label(__('quote.admin.fields.standard'))->placeholder('—'),
                            TextEntry::make('product_snapshot.key_specs')->label(__('quote.admin.fields.key_specs'))
                                ->listWithLineBreaks()->bulleted()->placeholder('—'),
                        ])->columnSpan(['sm' => 2]),
                    ]),
                    Section::make(__('quote.admin.sections.customer'))->columns(2)->schema([
                        TextEntry::make('customer_name')->label(__('quote.admin.fields.name')),
                        TextEntry::make('company')->label(__('quote.admin.fields.company')),
                        TextEntry::make('country_iso3')->label(__('quote.admin.fields.country'))
                            ->formatStateUsing(fn (string $state): string => Countries::name($state).' ('.$state.')'),
                        TextEntry::make('destination_port')->label(__('quote.admin.fields.destination'))->placeholder('—'),
                        TextEntry::make('phone_e164')->label(__('quote.admin.fields.phone'))
                            ->url(fn (QuoteRequest $record): string => 'tel:'.$record->phone_e164)
                            ->extraAttributes(['dir' => 'ltr'])->copyable(),
                        TextEntry::make('email')->label(__('quote.admin.fields.email'))->placeholder('—')
                            ->url(fn (QuoteRequest $record): ?string => $record->email ? 'mailto:'.$record->email : null)->copyable(),
                    ]),
                    Section::make(__('quote.admin.sections.order'))->columns(2)->schema([
                        TextEntry::make('quantity_mt')->label(__('quote.admin.fields.quantity'))
                            ->formatStateUsing(fn (QuoteRequest $record): string => $record->quantityLabel(app()->getLocale())),
                        TextEntry::make('packing_key')->label(__('quote.admin.fields.packing'))->placeholder('—')
                            ->formatStateUsing(fn (string $state): string => PackingType::byKey()->get($state)?->localized('name')->text ?? $state),
                        TextEntry::make('incoterm')->label(__('quote.admin.fields.incoterm'))->placeholder('—'),
                        TextEntry::make('delivery_window')->label(__('quote.admin.fields.delivery_window'))->placeholder('—')
                            ->formatStateUsing(fn (string $state): string => Carbon::createFromFormat('!Y-m', $state)?->locale(app()->getLocale())->translatedFormat('F Y') ?? $state),
                        TextEntry::make('payment_terms')->label(__('quote.admin.fields.payment'))->placeholder('—'),
                        TextEntry::make('notes')->label(__('quote.admin.fields.notes'))->placeholder('—')->columnSpanFull(),
                    ]),
                ])->columnSpan(['lg' => 2]),

                Group::make([
                    Section::make(__('quote.admin.sections.request'))->schema([
                        TextEntry::make('reference')->label(__('quote.admin.fields.reference'))->fontFamily('mono')->copyable(),
                        TextEntry::make('status')->label(__('quote.admin.fields.status'))->badge(),
                        TextEntry::make('created_at')->label(__('quote.admin.fields.received'))->dateTime('Y-m-d H:i', $tz),
                        TextEntry::make('assignee.name')->label(__('quote.admin.fields.assignee'))->placeholder(__('quote.admin.fields.unassigned')),
                        TextEntry::make('locale')->label(__('quote.admin.fields.language'))
                            ->formatStateUsing(fn (string $state): string => __('quote.mail.languages.'.$state)),
                        TextEntry::make('whatsapp_opened_at')->label(__('quote.admin.fields.whatsapp_opened'))
                            ->dateTime('Y-m-d H:i', $tz)->placeholder('—'),
                    ]),
                    Section::make(__('quote.admin.sections.timeline'))->schema([
                        ViewEntry::make('timeline')->hiddenLabel()->view('filament.quotes.timeline'),
                    ]),
                    Section::make(__('quote.admin.sections.source'))->collapsed()->schema([
                        TextEntry::make('source_url')->label(__('quote.admin.fields.source'))->placeholder('—')
                            ->url(fn (QuoteRequest $record): ?string => $record->source_url)->openUrlInNewTab()->limit(60),
                        TextEntry::make('utm_campaign')->label(__('quote.admin.fields.campaign'))->placeholder('—')
                            ->state(fn (QuoteRequest $record): ?string => implode(' / ', array_filter([$record->utm_source, $record->utm_medium, $record->utm_campaign])) ?: null),
                        TextEntry::make('user_agent')->label(__('quote.admin.fields.user_agent'))->placeholder('—')->limit(80),
                    ]),
                ])->columnSpan(['lg' => 1]),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [
            OffersRelationManager::class,
            NotesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuoteRequests::route('/'),
            'board' => QuoteBoard::route('/board'),
            'view' => ViewQuoteRequest::route('/{record}'),
        ];
    }
}
