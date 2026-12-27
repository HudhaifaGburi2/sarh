<?php

use App\Enums\QuoteStatus;
use App\Events\QuoteRequested;
use App\Livewire\QuoteForm;
use App\Mail\QuoteReceived;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Settings\SalesSettings;
use App\Support\Turnstile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;

/** A complete, valid request for the 60/70 grade (or a general one). */
function filledQuote(?Product $product = null, array $overrides = []): Testable
{
    $component = Livewire::test(QuoteForm::class, ['product' => $product?->id]);

    foreach ([
        'name' => 'أحمد خالد', 'company' => 'شركة الطرق الحديثة', 'country' => 'JOR', 'destination' => 'العقبة',
        'phoneCountry' => 'JOR', 'phone' => '0791234567', 'quantity' => '5000', 'packing' => 'drums_180kg',
        'incoterm' => 'CIF', 'consent' => true, ...$overrides,
    ] as $field => $value) {
        $component->set($field, $value);
    }

    return $component;
}

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    $this->grade = demoCatalogue();
});

it('opens with the grade and keeps only its own photos', function () {
    $other = Product::query()->where('slug', '!=', '60-70')->firstOrFail();

    Livewire::test(QuoteForm::class, ['product' => $this->grade->id])
        ->assertSet('productId', $this->grade->id)
        ->assertSee('بيتومين 60/70')
        ->assertSee('ASTM D946');

    Livewire::test(QuoteForm::class, ['product' => $this->grade->id, 'photo' => 999])
        ->assertSet('mediaId', null);

    $other->update(['is_published' => false]);
    Livewire::test(QuoteForm::class, ['product' => $other->id])
        ->assertSet('productId', null)
        ->assertSee(__('quote.product.choose_placeholder'));
});

it('switches grade from the sheet and resets packing the new grade lacks', function () {
    $pg = Product::query()->where('slug', 'pg-64-22')->firstOrFail();

    Livewire::test(QuoteForm::class, ['sheet' => true])
        ->call('prefill', $this->grade->id, null)
        ->assertSet('productId', $this->grade->id)
        ->set('packing', 'bitubag')
        ->call('pick', (string) $pg->id)
        ->assertSet('productId', $pg->id)
        ->assertSet('packing', '')
        ->call('pick', '')
        ->assertSet('productId', null)
        ->assertSet('choosingProduct', true);
});

it('explains every missing field in Arabic', function () {
    Livewire::test(QuoteForm::class, ['product' => $this->grade->id])
        ->call('submit')
        ->assertHasErrors(['name' => 'required', 'company' => 'required', 'country' => 'required',
            'phone' => 'required', 'quantity' => 'required', 'packing' => 'required', 'consent' => 'accepted'])
        ->assertSee('هذا الحقل مطلوب.')
        ->assertSee('نحتاج موافقتك لنتواصل معك بخصوص الطلب.');

    expect(QuoteRequest::count())->toBe(0);
});

it('checks the phone number against its country code', function () {
    filledQuote($this->grade, ['phone' => '12345'])->call('submit')->assertHasErrors('phone');
    filledQuote($this->grade, ['phoneCountry' => '', 'phone' => '0791234567'])->call('submit')->assertHasErrors('phone');
    filledQuote($this->grade, ['phoneCountry' => '', 'phone' => '+962 79 123 4567'])->call('submit')->assertHasNoErrors();
});

it('tells analytics what was asked for, never who asked', function () {
    filledQuote($this->grade)->call('submit')
        ->assertHasNoErrors()
        ->assertDispatched('quote-sent', fn (string $name, array $params): bool => $params === ['grade' => '60-70', 'form' => 'page', 'whatsapp' => false]);
});

it('stores the request with a snapshot, an E.164 phone and the number of its offer', function () {
    Event::fake([QuoteRequested::class]);

    filledQuote($this->grade, ['phone' => '٠٧٩١٢٣٤٥٦٧', 'quantity' => '٥٬٠٠٠', 'deliveryWindow' => now(config('sarh.display_timezone'))->addMonth()->format('Y-m'), 'payment' => 'lc'])
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('reference', fn (string $reference) => (bool) preg_match('/^SO-\d{8}-JOR-000005-O$/', $reference))
        ->assertSee('وصلنا طلبك');

    $quote = QuoteRequest::sole();

    expect($quote->status)->toBe(QuoteStatus::New)
        ->and($quote->phone_e164)->toBe('+962791234567')
        ->and((float) $quote->quantity_mt)->toBe(5000.0)
        ->and($quote->locale)->toBe('ar')
        ->and($quote->product_id)->toBe($this->grade->id)
        ->and($quote->product_snapshot['name'])->toBe('بيتومين 60/70')
        ->and($quote->product_snapshot['key_specs'])->toHaveCount(3)
        ->and($quote->product_snapshot['url'])->toBe($this->grade->publicUrl('ar'))
        ->and($quote->consent_at)->not->toBeNull()
        ->and($quote->ip_hash)->toHaveLength(64);

    Event::assertDispatched(QuoteRequested::class, fn ($event) => $event->quote->is($quote));
});

it('returns the wa.me link with the message once a number is set', function () {
    SalesSettings::fake(['whatsapp_number_e164' => '+9647701234567']);

    $component = filledQuote($this->grade)->call('submit')->assertHasNoErrors();
    $quote = QuoteRequest::sole();

    expect($component->get('whatsappUrl'))->toStartWith('https://wa.me/9647701234567?text=')
        ->toContain(rawurlencode($quote->reference))
        ->and($component->get('openedUrl'))->toContain('/quotes/'.$quote->id.'/opened');

    $component->assertSee(__('quote.success.open_whatsapp'));
});

it('keeps general requests without a product', function () {
    filledQuote(null, ['packing' => ''])->call('submit')->assertHasErrors('packing');
    filledQuote(null)->call('submit')->assertHasNoErrors();

    expect(QuoteRequest::sole()->product_snapshot)->toBeNull();
});

it('keeps honeypot submissions as spam and tells no one', function () {
    Event::fake([QuoteRequested::class]);

    filledQuote($this->grade, ['trap' => 'https://spam.example'])->call('submit')->assertHasNoErrors();

    // It takes no serial of the register: the next request has the first one.
    expect(QuoteRequest::sole())->status->toBe(QuoteStatus::Spam)->reference->toStartWith('QR-');
    filledQuote($this->grade)->call('submit')->assertHasNoErrors();
    expect(QuoteRequest::query()->genuine()->sole()->reference)->toEndWith('-JOR-000005-O');
    Event::assertDispatchedTimes(QuoteRequested::class, 1);
});

it('allows five requests a minute from one address', function () {
    foreach (range(1, 5) as $i) {
        filledQuote($this->grade, ['phone' => '079123456'.$i])->call('submit')->assertHasNoErrors();
    }

    filledQuote($this->grade, ['phone' => '0791234569'])->call('submit')
        ->assertHasErrors('form')
        ->assertSee('أرسلت طلبات كثيرة خلال وقت قصير');

    expect(QuoteRequest::count())->toBe(5);
});

it('refuses the request when Turnstile says no', function () {
    config(['sarh.turnstile.site_key' => 'site', 'sarh.turnstile.secret' => 'secret']);
    Http::fake([Turnstile::VERIFY_URL => Http::sequence()->push(['success' => false])->push(['success' => true])]);

    filledQuote($this->grade)->set('turnstileToken', 'token')->call('submit')->assertHasErrors('turnstileToken');
    expect(QuoteRequest::count())->toBe(0);

    filledQuote($this->grade)->set('turnstileToken', 'token')->call('submit')->assertHasNoErrors();
    expect(QuoteRequest::count())->toBe(1);
});

it('records the campaign that brought the visitor', function () {
    $this->get('/ar/products?utm_source=linkedin&utm_medium=post&utm_campaign=jordan-q1')->assertOk();
    $this->get('/ar/products?utm_source=google')->assertOk();

    expect(session('utm'))->toBe(['utm_source' => 'linkedin', 'utm_medium' => 'post', 'utm_campaign' => 'jordan-q1']);

    filledQuote($this->grade)->call('submit')->assertHasNoErrors();

    expect(QuoteRequest::sole())->utm_source->toBe('linkedin')->utm_campaign->toBe('jordan-q1');
});

it('emails sales in Arabic and notifies owners, admins and sales staff', function () {
    Mail::fake();
    SalesSettings::fake(['sales_email' => 'sales@example.test']);
    $owner = staff('owner');
    $sales = staff('sales');
    $editor = staff('editor');

    filledQuote($this->grade)->call('submit')->assertHasNoErrors();
    $quote = QuoteRequest::sole();

    Mail::assertSent(QuoteReceived::class, fn (QuoteReceived $mail) => $mail->hasTo('sales@example.test')
        && $mail->locale === 'ar' && $mail->quote->is($quote));

    expect($owner->notifications()->count())->toBe(1)
        ->and($sales->notifications()->count())->toBe(1)
        ->and($editor->notifications()->count())->toBe(0)
        ->and($sales->notifications()->first()->data['title'])->toContain($quote->reference);
});

it('renders the sales email with the request details', function () {
    $quote = QuoteRequest::factory()->create(['company' => 'شركة الطرق الحديثة', 'notes' => 'شحنتان']);

    $html = (new QuoteReceived($quote))->locale('ar')->render();

    expect($html)->toContain($quote->reference)->toContain('شركة الطرق الحديثة')->toContain('شحنتان')->toContain('/admin/quote-requests/'.$quote->id);
});

it('shows a link a visitor writes as text in the e-mail to the sales team', function () {
    $quote = QuoteRequest::factory()->create([
        'customer_name' => '[Open](https://evil.test/a)', 'notes' => '[Sign in to the admin](https://evil.test/b) ![x](https://evil.test/c.png)',
    ]);
    $html = (string) (new QuoteReceived($quote))->render();

    expect($html)->toContain('Sign in to the admin')->not->toContain('href="https://evil.test')->not->toContain('src="https://evil.test');
});

it('shows a link a visitor writes as text in the bell of the admin', function () {
    $sales = staff('sales');
    QuoteRequested::dispatch(QuoteRequest::factory()->create(['company' => '<a href="https://evil.test">Sign in</a>']));

    // What Filament draws from it.
    expect(str($sales->notifications()->sole()->data['title'])->sanitizeHtml()->toString())->toContain('Sign in')->not->toContain('<a');
});

it('marks WhatsApp as opened through the signed beacon only', function () {
    $quote = QuoteRequest::factory()->create();

    $this->post("/quotes/{$quote->id}/opened")->assertForbidden();
    expect($quote->refresh()->whatsapp_opened_at)->toBeNull();

    $this->post(URL::temporarySignedRoute('quotes.opened', now()->addHour(), ['quote' => $quote]))->assertNoContent();
    expect($quote->refresh()->whatsapp_opened_at)->not->toBeNull();
});

it('shows the form on /quote and the sheet everywhere else', function () {
    $this->get('/ar/quote?product='.$this->grade->id)
        ->assertOk()
        ->assertSee('data-quote-form', false)
        ->assertSee('بيتومين 60/70')
        ->assertDontSee('id="quote-sheet"', false);

    $this->get('/ar/products')->assertOk()->assertSee('id="quote-sheet"', false);
});

it('serves Livewire updates under the page locale', function () {
    expect(app(HandleRequests::class)->getUpdateUri())->toStartWith('/ar/livewire');
});

it('leaves quote links to the quote sheet: none of them uses wire:navigate', function () {
    demoCatalogue();

    $html = $this->get('/ar/products/bitumen/60-70')->assertOk()->getContent();
    preg_match_all('#<a\b[^>]*>#', (string) $html, $links);
    $quoteLinks = array_filter($links[0], fn (string $tag): bool => str_contains($tag, url('/ar/quote')));

    // Header, phone menu, footer, grade buttons, sticky bar, related grade cards.
    expect(count($quoteLinks))->toBeGreaterThan(4)
        ->and(array_filter($quoteLinks, fn (string $tag): bool => str_contains($tag, 'wire:navigate')))->toBe([]);
});
