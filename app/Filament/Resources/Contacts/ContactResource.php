<?php

namespace App\Filament\Resources\Contacts;

use App\Filament\Resources\Contacts\Pages\ManageContacts;
use App\Models\Contact;
use App\Models\ProductCategory;
use App\Support\Countries;
use App\Support\Phone;
use App\WhatsApp\WaMeChannel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Everyone who asked for a price, one for each WhatsApp number (ADR 0025). They come from the requests, never from here. */
class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 15;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('quote.contacts.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('quote.contacts.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('quote.admin.nav_group');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('quote.contacts.fields.name'))->required()->maxLength(120),
            TextInput::make('company')->label(__('quote.contacts.fields.company'))->maxLength(160),
            Select::make('country_iso3')->label(__('quote.contacts.fields.country'))->options(fn (): array => Countries::all())->searchable(),
            TextInput::make('email')->label(__('quote.contacts.fields.email'))->email()->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
            Toggle::make('wants_offers_at')->label(__('quote.contacts.fields.wants_offers'))->helperText(__('quote.contacts.wants_offers_hint'))->columnSpanFull()
                ->formatStateUsing(fn (?Contact $record): bool => $record?->wants_offers_at !== null)
                ->dehydrateStateUsing(fn (bool $state, ?Contact $record) => $state ? ($record->wants_offers_at ?? now()) : null),
            Textarea::make('note')->label(__('quote.contacts.fields.note'))->helperText(__('quote.contacts.note_hint'))->rows(3)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->defaultSort('last_request_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('quoteRequests.category')->withCount('quoteRequests'))
            ->columns([
                TextColumn::make('name')->label(__('quote.contacts.fields.name'))->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereAny(['name', 'company', 'email'], 'like', "%{$search}%")
                        ->orWhere('phone_e164', 'like', Phone::pattern($search)))
                    ->description(fn (Contact $record): ?string => $record->company),
                TextColumn::make('phone_e164')->label(__('quote.contacts.fields.phone'))->copyable()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('country_iso3')->label(__('quote.contacts.fields.country'))->formatStateUsing(fn (string $state): string => Countries::name($state)),
                TextColumn::make('products')->label(__('quote.contacts.fields.products'))->state(fn (Contact $record): string => $record->products())->placeholder('—'),
                TextColumn::make('quote_requests_count')->label(__('quote.contacts.fields.requests'))->sortable()->alignEnd(),
                IconColumn::make('wants_offers_at')->label(__('quote.contacts.fields.wants_offers'))->state(fn (Contact $record): bool => $record->wants_offers_at !== null)->boolean(),
                IconColumn::make('whatsapp_confirmed_at')->label(__('quote.contacts.fields.confirmed'))->state(fn (Contact $record): bool => $record->whatsapp_confirmed_at !== null)->boolean(),
                TextColumn::make('last_request_at')->label(__('quote.contacts.fields.last_request'))->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz)->sortable(),
            ])
            ->filters([
                SelectFilter::make('product')->label(__('quote.admin.fields.product'))
                    ->options(fn (): array => ProductCategory::query()->ordered()->get()->mapWithKeys(fn (ProductCategory $category): array => [$category->id => $category->localized('name')->text])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, string $id) => $query->whereHas('quoteRequests', fn (Builder $quote) => $quote->where('category_id', $id)))),
                SelectFilter::make('country_iso3')->label(__('quote.contacts.fields.country'))->searchable()
                    ->options(fn (): array => Contact::query()->whereNotNull('country_iso3')->distinct()->pluck('country_iso3')->mapWithKeys(fn (string $code): array => [$code => Countries::name($code)])->sort()->all()),
                TernaryFilter::make('wants_offers_at')->label(__('quote.contacts.fields.wants_offers'))->nullable(),
                TernaryFilter::make('whatsapp_confirmed_at')->label(__('quote.contacts.fields.confirmed'))->nullable(),
            ])
            ->recordActions([
                Action::make('chat')->label(__('quote.contacts.chat'))->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->iconButton()
                    ->url(fn (Contact $record): string => WaMeChannel::link($record->phone_e164))->openUrlInNewTab(),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContacts::route('/')];
    }
}
