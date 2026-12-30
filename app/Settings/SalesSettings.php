<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Sales contact settings, edited in the admin (Settings › Sales). The first values come
 * from SARH_WHATSAPP_E164 and SARH_SALES_EMAIL when the settings migration runs.
 */
class SalesSettings extends Settings
{
    /** E.164 with "+"; null while the owner has not given the WhatsApp Business number. */
    public ?string $whatsapp_number_e164;

    /** The customer's message to sales, per locale; see App\Quotes\QuoteMessage for the placeholders. */
    public string $whatsapp_template_ar;

    public string $whatsapp_template_en;

    /** Staff's first reply to a customer ("Reply on WhatsApp"), per locale. */
    public string $reply_template_ar;

    public string $reply_template_en;

    /** The message with a price, per locale; see App\Quotes\OfferMessage for the placeholders. */
    public string $offer_template_ar;

    public string $offer_template_en;

    /** Where new quotation requests are emailed; null sends none. */
    public ?string $sales_email;

    /** The website's requests go on with the WhatsApp bot while it is live, else with sales. */
    public bool $quotes_to_bot;

    /**
     * The products shown on the website and in the bot; the others are hidden, not deleted.
     *
     * @var list<string> values of App\Enums\ProductFamily
     */
    public array $products_sold;

    /**
     * The last serial given by hand in each country (SO-…-JOR-000004-…): numbers from the bot go on after it (ADR 0027).
     *
     * @var array<string, int> ISO alpha-3 => serial
     */
    public array $serials_used;

    public static function group(): string
    {
        return 'sales';
    }

    public function template(string $locale): string
    {
        return $locale === 'en' ? $this->whatsapp_template_en : $this->whatsapp_template_ar;
    }

    public function replyTemplate(string $locale): string
    {
        return $locale === 'en' ? $this->reply_template_en : $this->reply_template_ar;
    }
}
