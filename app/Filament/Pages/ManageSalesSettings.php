<?php

namespace App\Filament\Pages;

use App\Enums\Incoterm;
use App\Enums\PaymentTerms;
use App\Enums\ProductFamily;
use App\Filament\Support\PhoneInput;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\QuoteOffer;
use App\Models\QuoteRequest;
use App\Quotes\OfferMessage;
use App\Quotes\QuoteMessage;
use App\Quotes\SubmitQuote;
use App\Quotes\Templates;
use App\Settings\SalesSettings;
use App\Support\Countries;
use App\Support\Digits;
use App\Support\References;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Settings › Sales: the WhatsApp Business number, the sales email, and the WhatsApp texts
 * in both languages, each with a live preview filled from a sample request.
 */
class ManageSalesSettings extends SettingsPage
{
    protected static string $settings = SalesSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static ?int $navigationSort = 90;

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
        return __('quote.settings.title');
    }

    public function getTitle(): string
    {
        return __('quote.settings.title');
    }

    public function getSavedNotificationTitle(): string
    {
        return __('quote.settings.saved');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('quote.settings.contact'))->columns(2)->columnSpanFull()->schema([
                PhoneInput::make('whatsapp_number_e164')->label(__('quote.settings.whatsapp_number'))
                    ->helperText(__('quote.settings.whatsapp_number_hint'))->maxLength(20),
                TextInput::make('sales_email')->label(__('quote.settings.sales_email'))
                    ->helperText(__('quote.settings.sales_email_hint'))
                    ->email()->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
                CheckboxList::make('products_sold')->label(__('quote.settings.sold'))->helperText(__('quote.settings.sold_hint'))
                    ->options(array_column(array_map(fn (ProductFamily $family): array => [$family->value, $family->getLabel()], ProductFamily::cases()), 1, 0))->required()->columns(3)->columnSpanFull(),
                Toggle::make('quotes_to_bot')->label(__('quote.settings.quotes_to_bot'))->helperText(__('quote.settings.quotes_to_bot_hint'))->columnSpanFull(),
                KeyValue::make('serials_used')->label(__('quote.settings.serials'))->helperText(__('quote.settings.serials_hint'))
                    ->keyLabel(__('quote.settings.serials_country'))->valueLabel(__('quote.settings.serials_last'))->addActionLabel(__('quote.settings.serials_add'))
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        foreach (self::serials((array) $value) as $country => $serial) {
                            if (! Countries::exists((string) $country) || ! preg_match('/^\d{1,6}$/', $serial)) {
                                $fail(__('quote.settings.serials_wrong'));

                                return;
                            }
                        }
                    })
                    ->dehydrateStateUsing(fn (?array $state): array => array_map(intval(...), self::serials($state ?? [])))->columnSpanFull(),
            ]),
            self::templates('whatsapp_template', __('quote.settings.templates'),
                __('quote.settings.templates_hint', ['placeholders' => implode(' ', array_map(fn (string $key): string => '{'.$key.'}', QuoteMessage::PLACEHOLDERS))]),
                Templates::QUOTE, fn (string $template, string $locale): string => QuoteMessage::forSales(self::sample($locale), $template)),
            self::templates('reply_template', __('quote.settings.replies'), __('quote.settings.replies_hint'),
                Templates::REPLY, fn (string $template, string $locale): string => QuoteMessage::reply(self::sample($locale), $template), rows: 3),
            self::templates('offer_template', __('quote.settings.offers'),
                __('quote.settings.offers_hint', ['placeholders' => implode(' ', array_map(fn (string $key): string => '{'.$key.'}', ['name', 'company', 'product', 'packing', 'quantity', 'incoterm', 'payment', ...OfferMessage::PLACEHOLDERS]))]),
                ['ar' => __('quote.offer', [], 'ar'), 'en' => __('quote.offer', [], 'en')], fn (string $template, string $locale): string => OfferMessage::text(self::sampleOffer($locale), $template)),
        ]);
    }

    /**
     * As people type them: "jor" and "٤".
     *
     * @param  array<array-key, mixed>  $typed  rows of key and value, as the field keeps them, or country => serial
     * @return array<string, string>
     */
    private static function serials(array $typed): array
    {
        return collect($typed)->map(fn (mixed $row, int|string $country): array => is_array($row) ? [(string) ($row['key'] ?? ''), (string) ($row['value'] ?? '')] : [(string) $country, (string) $row])
            ->filter(fn (array $row): bool => implode('', $row) !== '')
            ->mapWithKeys(fn (array $row): array => [strtoupper(trim($row[0])) => Digits::latin(trim($row[1]))])->all();
    }

    /**
     * One message in Arabic and English, side by side, each with its live preview and a
     * "restore the original text" action.
     *
     * @param  array<string, string>  $defaults
     * @param  Closure(string, string): string  $render
     */
    private static function templates(string $field, string $title, string $hint, array $defaults, Closure $render, int $rows = 18): Section
    {
        $column = fn (string $locale): array => [
            Textarea::make("{$field}_{$locale}")->label(__("quote.settings.template_{$locale}"))
                ->required()->rows($rows)->maxLength(3000)->live(debounce: 600)
                ->extraInputAttributes(['dir' => $locale === 'ar' ? 'rtl' : 'ltr', 'lang' => $locale])
                ->hintAction(Action::make("restore_{$field}_{$locale}")
                    ->label(__('quote.settings.restore'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->requiresConfirmation()
                    ->action(fn (Set $set) => $set("{$field}_{$locale}", $defaults[$locale]))),
            View::make('filament.forms.message-preview')
                ->viewData(function (Get $get) use ($field, $locale, $render): array {
                    $message = $render((string) $get("{$field}_{$locale}"), $locale);

                    return [
                        'label' => __('quote.settings.preview'),
                        'message' => $message,
                        'locale' => $locale,
                        'length' => mb_strlen($message),
                        'max' => QuoteMessage::MAX_LENGTH,
                    ];
                }),
        ];

        return Section::make($title)->description($hint)->columnSpanFull()->schema([
            Grid::make(['default' => 1, 'xl' => 2])->schema([
                Grid::make(1)->schema($column('ar')),
                Grid::make(1)->schema($column('en')),
            ]),
        ]);
    }

    /** A price that is never saved. */
    private static function sampleOffer(string $locale): QuoteOffer
    {
        $quote = self::sample($locale);

        return (new QuoteOffer([
            'price_per_ton' => '100', 'quantity_mt' => (string) $quote->quantity_mt, 'incoterm' => $quote->incoterm, 'place' => $quote->destination_port,
            'payment_terms' => $quote->payment_terms, 'valid_until' => now()->addDays(7), 'language' => $locale,
        ]))->setRelation('quoteRequest', $quote);
    }

    /** A request that is never saved, to fill the previews. */
    private static function sample(string $locale): QuoteRequest
    {
        $product = Product::query()->published()->ordered()->forCards()->first();
        $sample = (array) __('quote.settings.sample', [], $locale);

        return new QuoteRequest([
            'reference' => 'SO-'.References::day(now()).'-JOR-000042-O',
            'locale' => $locale,
            'product_snapshot' => $product ? SubmitQuote::snapshot($product, $product->cardImage(), $locale) : null,
            'customer_name' => $sample['name'] ?? '',
            'company' => $sample['company'] ?? '',
            'country_iso3' => 'JOR',
            'destination_port' => $sample['destination'] ?? '',
            'phone_e164' => '+962791234567',
            'quantity_mt' => 5000,
            'packing_key' => $product?->packingTypes()->first()->key ?? PackingType::byKey()->keys()->first(),
            'incoterm' => Incoterm::Cif,
            'delivery_window' => now()->addMonths(2)->format('Y-m'),
            'payment_terms' => PaymentTerms::LetterOfCredit,
            'notes' => $sample['notes'] ?? '',
        ]);
    }
}
