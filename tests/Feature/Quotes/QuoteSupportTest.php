<?php

use App\Certificates\Quantity;
use App\Models\QuoteRequest;
use App\Quotes\QuoteMessage;
use App\Settings\SalesSettings;
use App\Support\Countries;
use App\Support\Digits;
use App\Support\References;
use App\Support\Weight;
use App\WhatsApp\WaMeChannel;
use App\WhatsApp\WhatsAppChannel;
use Illuminate\Support\Carbon;

it('lists current countries by alpha-3 code, named and sorted per language', function () {
    $ar = Countries::all('ar');
    $en = Countries::all('en');

    expect(count($en))->toBeGreaterThan(240)
        ->and($en)->toHaveKey('SAU')->not->toHaveKey('KSA')
        ->and($en['JOR'])->toBe('Jordan')
        ->and($ar['JOR'])->toBe('الأردن')
        ->and(Countries::alpha2('IRQ'))->toBe('IQ')
        ->and(Countries::exists('XXX'))->toBeFalse()
        ->and(array_key_first($en))->toBe('AFG');
});

it('numbers references per Baghdad day and never reuses one', function () {
    // 22:30 UTC is already the next day in Baghdad (UTC+3).
    $late = Carbon::parse('2026-12-20 22:30:00', 'UTC');

    expect(References::next('QR', $late))->toBe('QR-20261221-0001')
        ->and(References::next('QR', $late))->toBe('QR-20261221-0002')
        ->and(References::next('QR', Carbon::parse('2026-12-20 10:00:00', 'UTC')))->toBe('QR-20261220-0001')
        ->and(References::format('QR', $late, 42))->toBe('QR-20261221-0042');
});

it('numbers offers in the format of the company, with a serial for each country', function () {
    $day = Carbon::parse('2026-12-20 22:30:00', 'UTC');

    expect(References::offer('CHN', at: $day))->toBe('SO-20261221-CHN-000001-O')
        ->and(References::offer('CHN', at: $day->copy()->addMonth()))->toBe('SO-20270121-CHN-000002-O')
        ->and(References::offer('IND', at: $day))->toBe('SO-20261221-IND-000001-O')
        // After the serials of the register, also when more are given there later.
        ->and(References::offer('JOR', 4, $day))->toBe('SO-20261221-JOR-000005-O')
        ->and(References::offer('JOR', 4, $day))->toBe('SO-20261221-JOR-000006-O')
        ->and(References::offer('JOR', 9, $day))->toBe('SO-20261221-JOR-000010-O')
        ->and(References::offer('JOR', 9, $day))->toBe('SO-20261221-JOR-000011-O');
});

it('reads Arabic-Indic digits and separators', function () {
    expect(Digits::latin('٠٧٩١٢٣٤٥٦٧'))->toBe('0791234567')
        ->and(Digits::number('٥٬٠٠٠'))->toBe('5000')
        ->and(Digits::number('1,250.5'))->toBe('1250.5')
        ->and(Digits::number('۱۲٫۵'))->toBe('12.5');
});

it('fills the template and leaves out lines whose fields are all empty', function () {
    $message = QuoteMessage::fill("رقم الطلب: {reference}\nالدفع: {payment}\n\n\n\nالاسم: {name}\nثابت", [
        'reference' => 'QR-20261220-0001', 'payment' => '', 'name' => 'أحمد',
    ]);

    expect($message)->toBe("رقم الطلب: QR-20261220-0001\n\nالاسم: أحمد\nثابت");
});

it('builds the customer message in the request language with every detail', function () {
    demoCatalogue();
    $quote = QuoteRequest::factory()->create([
        'locale' => 'ar', 'country_iso3' => 'JOR', 'destination_port' => 'Aqaba', 'phone_e164' => '+962791234567',
        'quantity_mt' => 5000, 'delivery_window' => '2027-02', 'notes' => null,
    ]);

    $message = QuoteMessage::forSales($quote);

    expect($message)
        ->toStartWith('السلام عليكم، أرغب بطلب عرض سعر من صرح الأفق')
        ->toContain("رقم الطلب: {$quote->reference}")
        ->toContain('الكمية: 5,000 طن متري')
        ->toContain('ميناء الوجهة: Aqaba')
        ->toContain('البلد: الأردن')
        ->toContain("الهاتف: \u{2066}+962 7 9123 4567\u{2069}")
        ->toContain('الشروط: CIF')
        ->toContain('فبراير 2027')
        ->not->toContain('ملاحظات:')
        ->not->toContain('{');
});

it('keeps spec values left to right inside Arabic text', function () {
    $grade = demoCatalogue();

    // Plain text (WhatsApp, email, link previews) has no markup to keep "60–70" from
    // turning into "70–60" next to Arabic, so the value carries Unicode isolates.
    expect($grade->keySpecLines('ar')[0])->toBe("الاختراق عند 25\u{00A0}°م \u{2066}60–\u{2060}70\u{00A0}0.1\u{00A0}mm\u{2069}")
        ->and($grade->keySpecLines('en')[0])->toBe("Penetration at 25\u{00A0}°C \u{2066}60–\u{2060}70\u{00A0}0.1\u{00A0}mm\u{2069}");
});

it('shortens long notes to keep the message under 1,500 characters', function () {
    $quote = QuoteRequest::factory()->create(['notes' => str_repeat('ملاحظة طويلة جداً ', 200)]);

    $message = QuoteMessage::forSales($quote);

    expect(mb_strlen($message))->toBeLessThanOrEqual(QuoteMessage::MAX_LENGTH)
        ->and($message)->toContain('…')
        ->and($message)->toContain($quote->reference);
});

it('builds wa.me links with digits only and rawurlencoded text', function () {
    expect(WaMeChannel::link('+964 770 123 4567', 'رقم الطلب: QR-1 & more'))
        ->toBe('https://wa.me/9647701234567?text='.rawurlencode('رقم الطلب: QR-1 & more'))
        ->and(WaMeChannel::link('+9647701234567'))->toBe('https://wa.me/9647701234567');
});

it('falls back to the contact page until a WhatsApp number is set', function () {
    $this->refreshApplicationWithLocale('ar');
    $quote = QuoteRequest::factory()->create();
    $channel = app(WhatsAppChannel::class);

    expect($channel->isConfigured())->toBeFalse()
        ->and($channel->chatLink('hello'))->toBe(route('contact'))
        ->and($channel->quoteLink($quote))->toBeNull()
        // Staff can always reply: the customer's number is known.
        ->and($channel->replyLink($quote))->toStartWith('https://wa.me/'.ltrim($quote->phone_e164, '+').'?text=');

    SalesSettings::fake(['whatsapp_number_e164' => '+9647701234567']);

    expect(app(WhatsAppChannel::class)->quoteLink($quote))
        ->toStartWith('https://wa.me/9647701234567?text=')
        ->toContain(rawurlencode($quote->reference));
});

it('greets the customer by name in the reply, quoting the reference', function () {
    $quote = QuoteRequest::factory()->create(['locale' => 'en', 'customer_name' => 'Sam Lee']);

    expect(QuoteMessage::reply($quote))
        ->toBe("Hello Sam Lee, this is the sales team at Sarh Al-Ofuq about your request {$quote->reference} (بيتومين 60/70).");
});

it('never reads a decimal comma as thousands', function (string $typed) {
    expect(is_numeric(Digits::number($typed)))->toBeFalse()->and(Weight::kg($typed))->toBeNull();
})->with(['12,50', '9,4', '٩،٤', '34,81', '0,500', '1,2,5,0', '99999999,99', '12,5000']);

it('reads a comma before one or two digits in a manufacturer\'s file as a decimal, and refuses the rest', function (string $typed, ?int $kg) {
    expect(Quantity::kg($typed))->toBe($kg);
})->with([['12,50', 12500], ['9,4', 9400], ['٩،٤', 9400], ['34,81', 34810], ['0,500', null], ['1,2,5,0', null], ['99999999,99', null], ['12,5000', null]]);
