<?php

namespace App\Quotes;

use App\Enums\QuoteStatus;
use App\Events\QuoteRequested;
use App\Http\Middleware\CaptureUtm;
use App\Models\Media;
use App\Models\Product;
use App\Models\QuoteRequest;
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
    /**
     * @param  array<string, mixed>  $data  validated form data, phone already in E.164
     * @param  array{name?: string, standard?: string}  $chosen  what they asked for in the WhatsApp bot, in place of the catalogue's words
     * @param  Request|null  $request  null when it did not come from a page, such as from WhatsApp
     */
    public function __invoke(array $data, ?Product $product, ?Media $photo, ?Request $request, array $chosen = []): QuoteRequest
    {
        $locale = app()->getLocale();
        $utm = $request ? (array) session()->get(CaptureUtm::SESSION_KEY, []) : [];

        $quote = QuoteRequest::query()->create([
            ...$data,
            'reference' => References::next('QR'),
            'locale' => $locale,
            'product_id' => $product?->getKey(),
            'product_snapshot' => $product ? [...self::snapshot($product, $photo, $locale), ...$chosen] : ($chosen ?: null),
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
            QuoteRequested::dispatch($quote);
        }

        return $quote;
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
