<?php

namespace App\Filament\Pages;

use App\Enums\Incoterm;
use App\Enums\PaymentTerms;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Quotes\QuoteMessage;
use App\Quotes\SubmitQuote;
use App\Quotes\Templates;
use App\Settings\SalesSettings;
use App\Support\References;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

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
                TextInput::make('whatsapp_number_e164')->label(__('quote.settings.whatsapp_number'))
                    ->helperText(__('quote.settings.whatsapp_number_hint'))
                    ->tel()->maxLength(20)->extraInputAttributes(['dir' => 'ltr'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (filled($value) && self::e164((string) $value) === null) {
                            $fail(__('quote.settings.invalid_number'));
                        }
                    })
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? self::e164($state) : null),
                TextInput::make('sales_email')->label(__('quote.settings.sales_email'))
                    ->helperText(__('quote.settings.sales_email_hint'))
                    ->email()->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
            ]),
            self::templates('whatsapp_template', __('quote.settings.templates'),
                __('quote.settings.templates_hint', ['placeholders' => implode(' ', array_map(fn (string $key): string => '{'.$key.'}', QuoteMessage::PLACEHOLDERS))]),
                Templates::QUOTE, fn (string $template, string $locale): string => QuoteMessage::forSales(self::sample($locale), $template)),
            self::templates('reply_template', __('quote.settings.replies'), __('quote.settings.replies_hint'),
                Templates::REPLY, fn (string $template, string $locale): string => QuoteMessage::reply(self::sample($locale), $template), rows: 3),
        ]);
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

    /** A request that is never saved, to fill the previews. */
    private static function sample(string $locale): QuoteRequest
    {
        $product = Product::query()->published()->ordered()->forCards()->first();
        $sample = (array) __('quote.settings.sample', [], $locale);

        return new QuoteRequest([
            'reference' => References::format('QR', now(), 42),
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
