<?php

namespace App\Quotes;

use App\Models\PackingType;
use App\Models\QuoteRequest;
use App\Settings\SalesSettings;
use App\Support\Locales;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * The WhatsApp texts for a quotation request, in the request's language, from the
 * templates in Settings › Sales. A line whose placeholders all come out empty is left out,
 * so an unanswered optional field leaves no "Payment:" with nothing after it.
 */
final class QuoteMessage
{
    /** WhatsApp handles long texts, but a prefilled message this size stays readable. */
    public const MAX_LENGTH = 1500;

    public const PLACEHOLDERS = [
        'reference', 'product', 'standard', 'key_specs', 'quantity', 'packing', 'incoterm',
        'destination', 'delivery_window', 'payment', 'name', 'company', 'country', 'phone',
        'notes', 'photo_url', 'product_url',
    ];

    /** The customer's message to sales. */
    public static function forSales(QuoteRequest $quote, ?string $template = null): string
    {
        $template ??= app(SalesSettings::class)->template($quote->locale);
        $values = self::values($quote);
        $message = self::fill($template, $values);

        // Too long: shorten the notes, which are the only free text.
        $over = mb_strlen($message) - self::MAX_LENGTH;
        if ($over > 0 && $values['notes'] !== '') {
            $values['notes'] = Str::limit($values['notes'], max(0, mb_strlen($values['notes']) - $over - 1), '…');
            $message = self::fill($template, $values);
        }

        return $message;
    }

    /** The customer's first words to the bot, which reads the number of the request in them. */
    public static function forBot(QuoteRequest $quote): string
    {
        return __($quote->productName() === '' ? 'quote.bot_message_general' : 'quote.bot_message', ['reference' => $quote->reference, 'product' => $quote->productName()], $quote->locale);
    }

    /** Staff's first reply to the customer. */
    public static function reply(QuoteRequest $quote, ?string $template = null): string
    {
        $template ??= app(SalesSettings::class)->replyTemplate($quote->locale);

        return self::fill($template, self::values($quote));
    }

    /** @param array<string, string> $values */
    public static function fill(string $template, array $values): string
    {
        $lines = [];
        foreach (preg_split('/\R/u', trim($template)) ?: [] as $line) {
            preg_match_all('/\{(\w+)\}/', $line, $found);
            $keys = array_values(array_intersect($found[1], [...self::PLACEHOLDERS, ...OfferMessage::PLACEHOLDERS]));

            // Drop the line when it has placeholders and every one of them is empty.
            if ($keys !== [] && array_filter($keys, fn (string $key): bool => ($values[$key] ?? '') !== '') === []) {
                continue;
            }

            $lines[] = preg_replace_callback('/\{(\w+)\}/', fn (array $m): string => $values[$m[1]] ?? $m[0], $line);
        }

        // No more than one blank line in a row, none at the ends.
        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * The placeholders' values, in the request's language unless another is given (the
     * sales email is in Arabic whatever the customer's language).
     *
     * @return array<string, string>
     */
    public static function values(QuoteRequest $quote, ?string $locale = null): array
    {
        $locale ??= $quote->locale;
        $snapshot = $quote->product_snapshot ?? [];

        return [
            'reference' => $quote->reference,
            'product' => (string) ($snapshot['name'] ?? ''),
            'standard' => (string) ($snapshot['standard'] ?? ''),
            'key_specs' => implode(Locales::listSeparator($locale), $snapshot['key_specs'] ?? []),
            'quantity' => $quote->quantityLabel($locale),
            'packing' => $quote->packing_key ? (string) (PackingType::byKey()->get($quote->packing_key)?->getTranslation('name', $locale) ?? $quote->packing_key) : '',
            'incoterm' => $quote->incoterm->value ?? '',
            'destination' => (string) ($quote->destination_port ?: $quote->city),
            'delivery_window' => self::month($quote->delivery_window, $locale),
            'payment' => $quote->payment_terms ? __('quote.payment.'.$quote->payment_terms->value, [], $locale) : '',
            'name' => $quote->customer_name,
            'company' => $quote->company,
            'country' => $quote->countryName($locale),
            'phone' => self::phone($quote->phone_e164),
            'notes' => trim((string) $quote->notes),
            'photo_url' => (string) ($snapshot['photo_url'] ?? ''),
            'product_url' => filled($snapshot['url'] ?? null) ? $snapshot['url'].'?q='.$quote->reference : '',
        ];
    }

    private static function month(?string $window, string $locale): string
    {
        if (! $window || ! preg_match('/^\d{4}-\d{2}$/', $window)) {
            return '';
        }

        return Carbon::createFromFormat('!Y-m', $window)->locale($locale)->translatedFormat('F Y');
    }

    /**
     * "+962 7 9123 4567", isolated left to right (U+2066 … U+2069): in an Arabic message the
     * space-separated groups would otherwise run right to left ("4567 9123 7 962+").
     */
    private static function phone(string $e164): string
    {
        try {
            $phone = (new PhoneNumber($e164))->formatInternational();
        } catch (Throwable) {
            $phone = $e164;
        }

        return "\u{2066}{$phone}\u{2069}";
    }
}
