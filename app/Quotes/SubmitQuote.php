<?php

namespace App\Quotes;

use App\Contacts\KeepContact;
use App\Enums\ProductFamily;
use App\Enums\QuoteStatus;
use App\Events\QuoteRequested;
use App\Http\Middleware\CaptureUtm;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\QuoteRequest;
use App\Orders\ContractNumber;
use App\Settings\SalesSettings;
use App\Support\Countries;
use App\Support\Phone;
use App\Support\References;
use App\Support\ShareLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Stores a validated quotation request with a snapshot of the grade as the customer saw
 * it, then announces it (QuoteRequested) unless it is spam. The snapshot keeps the request readable after
 * the grade is edited or removed.
 */
final class SubmitQuote
{
    public function __construct(private readonly KeepContact $contact, private readonly SalesSettings $settings) {}

    /**
     * @param  array<string, mixed>  $data  validated form data, phone already in E.164
     * @param  array{name?: string, standard?: string}  $chosen  what they asked for on the card or in the WhatsApp bot, in place of the catalogue's words
     * @param  ProductCategory|ProductFamily|null  $of  which of the products it is, when no grade says it
     * @param  Request|null  $request  null when it did not come from a page, such as from WhatsApp
     */
    public function __invoke(array $data, ?Product $product, ?Media $photo, ?Request $request, array $chosen = [], ProductCategory|ProductFamily|null $of = null): QuoteRequest
    {
        $locale = app()->getLocale();
        $utm = $request ? (array) session()->get(CaptureUtm::SESSION_KEY, []) : [];

        $quote = QuoteRequest::query()->create([
            ...$data,
            'reference' => ($data['status'] ?? null) === QuoteStatus::Spam ? References::next('QR') : $this->offerNumber($data),
            'locale' => $locale,
            'product_id' => $product?->getKey(),
            'category_id' => $product->category_id ?? ($of instanceof ProductFamily ? ProductCategory::query()->where('family', $of)->ordered()->value('id') : $of?->getKey()),
            'product_snapshot' => $product ? [...self::snapshot($product, $photo, $locale), ...$chosen, ...self::isOtherStandard($product, $chosen) ? ['key_specs' => []] : []] : ($chosen ?: null),
            'media_id' => $photo?->getKey(),
            'consent_at' => now(),
            'source_url' => $request ? Str::limit((string) ($request->headers->get('referer') ?? $request->fullUrl()), 490, '') : null,
            'utm_source' => $request ? $utm['utm_source'] ?? null : 'whatsapp',
            'utm_medium' => $utm['utm_medium'] ?? null,
            'utm_campaign' => $utm['utm_campaign'] ?? null,
            // Enough to spot repeat senders, without storing the address itself.
            'ip_hash' => $request?->ip() ? hash_hmac('sha256', $request->ip(), (string) config('app.key')) : null,
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);

        // Spam (a filled honeypot) is kept for staff to look at, but announced to no one.
        if ($quote->status !== QuoteStatus::Spam) {
            // From the chat, WhatsApp has proved the number.
            ($this->contact)($quote, provenByWhatsApp: $request === null);
            QuoteRequested::dispatch($quote);
        }

        return $quote;
    }

    /**
     * A request gets the number of its offer at once, under the country of the phone (ADR 0027). Spam takes no serial of the register.
     * Shared prefixes (+1, +7) are told apart by the whole number; a number of no country counts for the country they chose.
     *
     * @param  array<string, mixed>  $data
     */
    private function offerNumber(array $data): string
    {
        $country = Countries::fromAlpha2(Phone::country((string) $data['phone_e164'])) ?? (string) $data['country_iso3'];

        return References::offer($country, max((int) ($this->settings->serials_used[$country] ?? 0), ContractNumber::lastSerial($country)));
    }

    /**
     * They asked for the grade under another standard: the catalogue's limits are not that standard's.
     *
     * @param  array{name?: string, standard?: string}  $chosen
     */
    private static function isOtherStandard(Product $product, array $chosen): bool
    {
        return filled($chosen['standard'] ?? null) && ! str_contains((string) $product->standard, $chosen['standard']);
    }

    /** @return array{name: string, grade_code: string|null, standard: string|null, category: string, key_specs: list<string>, photo_url: string|null, url: string} */
    public static function snapshot(Product $product, ?Media $photo, string $locale): array
    {
        $product->loadMissing(['category', 'specs']);

        return [
            'name' => $product->localized('name', $locale)->text,
            'grade_code' => $product->grade_code,
            'standard' => $product->standard,
            'category' => $product->category->localized('name', $locale)->text,
            'key_specs' => $product->keySpecLines($locale),
            'photo_url' => $photo ? ShareLinks::forMedia($photo, $locale) : null,
            'url' => $product->publicUrl($locale),
        ];
    }
}
