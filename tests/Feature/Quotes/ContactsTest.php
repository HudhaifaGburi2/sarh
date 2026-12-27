<?php

/*
 * One contact for each WhatsApp number that asked for a price, and where the request goes on (ADR 0025).
 */

use App\Contacts\ContactExport;
use App\Enums\ProductFamily;
use App\Enums\QuoteStatus;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contacts\Pages\ManageContacts;
use App\Livewire\QuoteForm;
use App\Models\Contact;
use App\Models\ProductCategory;
use App\Models\QuoteRequest;
use App\Orders\ContractNumber;
use App\Quotes\SubmitQuote;
use App\Settings\BotSettings;
use App\Settings\SalesSettings;
use App\WhatsApp\WhatsAppChannel;
use Livewire\Livewire;

const CARD_BUYER = '962791234567';

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    $this->grade = demoCatalogue();
});

/** @param array<string, mixed> $with */
function sendsRequest(array $with = []): QuoteRequest
{
    $form = Livewire::test(QuoteForm::class, ['product' => test()->grade->id]);

    foreach (['name' => 'أحمد خالد', 'company' => 'شركة الطرق', 'country' => 'JOR', 'phoneCountry' => 'JOR', 'phone' => '0791234567', 'quantity' => '500', 'packing' => 'drums_180kg', 'consent' => true, ...$with] as $field => $value) {
        $form->set($field, $value);
    }

    $form->call('submit')->assertHasNoErrors();

    return QuoteRequest::query()->latest('id')->firstOrFail();
}

function botIsLive(): void
{
    openWhatsAppBot();
    config(['sarh.whatsapp.gateway' => null]);
    app(BotSettings::class)->fill(['bot_phone_e164' => '+9647700000001'])->save();
}

it('keeps one contact for a number, as they wrote themselves the last time', function () {
    sendsRequest(['email' => 'a@example.test']);
    expect(Contact::sole())->phone_e164->toBe('+'.CARD_BUYER)->company->toBe('شركة الطرق')->wants_offers_at->toBeNull()->whatsapp_confirmed_at->toBeNull();

    sendsRequest(['company' => 'شركة الجسور', 'offers' => true]);
    expect(Contact::sole())->company->toBe('شركة الجسور')->email->toBe('a@example.test')->wants_offers_at->not->toBeNull()
        ->and(QuoteRequest::query()->latest('id')->first()->offers_consent_at)->not->toBeNull();

    // An empty box is no withdrawal.
    sendsRequest();
    expect(Contact::sole())->wants_offers_at->not->toBeNull()->and(Contact::sole()->quoteRequests()->count())->toBe(3);
});

it('keeps no contact of spam', function () {
    sendsRequest(['trap' => 'x']);

    expect(QuoteRequest::sole()->status)->toBe(QuoteStatus::Spam)->and(Contact::query()->count())->toBe(0);
});

it('lets nobody change a confirmed contact by typing its number on the website', function () {
    Contact::factory()->create(['phone_e164' => '+'.CARD_BUYER, 'name' => 'سارة', 'company' => 'شركتها', 'whatsapp_confirmed_at' => now()]);

    sendsRequest(['offers' => true]);

    expect(Contact::sole())->name->toBe('سارة')->company->toBe('شركتها')->wants_offers_at->toBeNull();
});

it('goes to sales until the bot really answers', function () {
    $channel = fn () => app()->make(WhatsAppChannel::class);
    app(SalesSettings::class)->fill(['whatsapp_number_e164' => '+9647709999999'])->save();
    app(BotSettings::class)->fill(['bot_phone_e164' => '+9647700000001'])->save();
    $quote = QuoteRequest::factory()->create();

    // The number is written, but the bot is off here.
    expect($channel()->quotesGoToBot())->toBeFalse()->and($channel()->quoteLink($quote))->toStartWith('https://wa.me/9647709999999?');

    // Only trying it out: nobody would answer.
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator']);
    expect($channel()->quotesGoToBot())->toBeFalse();

    config(['sarh.whatsapp.gateway' => null]);
    expect($channel()->quoteLink($quote))->toStartWith('https://wa.me/9647700000001?')->toContain($quote->reference);

    // Staff want them back.
    app(SalesSettings::class)->fill(['quotes_to_bot' => false])->save();
    expect($channel()->quoteLink($quote))->toStartWith('https://wa.me/9647709999999?');

    app(SalesSettings::class)->fill(['quotes_to_bot' => true])->save();
    app(BotSettings::class)->fill(['bot_phone_e164' => null])->save();
    expect($channel()->quotesGoToBot())->toBeFalse();
});

it('confirms the request in the chat to the phone that sent it', function (string $locale) {
    botIsLive();
    app()->setLocale($locale);
    $quote = sendsRequest();
    parse_str((string) parse_url((string) app(WhatsAppChannel::class)->quoteLink($quote), PHP_URL_QUERY), $link);

    writes($link['text'], CARD_BUYER);

    expect(botAnswer()['text'])->toContain($quote->reference)->toContain('500')->not->toContain('*:')
        ->and($quote->refresh()->whatsapp_opened_at)->not->toBeNull()
        ->and($quote->organization_id)->not->toBeNull()
        ->and(Contact::sole()->whatsapp_confirmed_at)->not->toBeNull();
})->with(['ar', 'en']);

it('numbers requests of the website and the bot from one series, by the country of the phone', function () {
    botIsLive();
    $data = ['customer_name' => 'سام', 'company' => 'شركة', 'country_iso3' => 'JOR', 'phone_e164' => '+'.CARD_BUYER, 'quantity_mt' => 5];
    $numbers = [
        sendsRequest()->reference,
        app(SubmitQuote::class)($data, null, null, null, [], ProductFamily::Sulfur)->reference,
        sendsRequest()->reference,
        // An Iraqi number that wants it in Jordan.
        sendsRequest(['phoneCountry' => 'IRQ', 'phone' => '07700000033'])->reference,
    ];
    expect(array_map(fn (string $number): string => substr($number, 12), $numbers))->toBe(['JOR-000005-O', 'JOR-000006-O', 'JOR-000007-O', 'IRQ-000001-O'])
        ->and(ContractNumber::fromOffer($numbers[0]))->toEndWith('-JOR-000005-C');
});

it('says where the goods go, without the country of the client behind it', function () {
    botIsLive();
    $quote = sendsRequest(['country' => 'IRQ', 'phoneCountry' => 'IRQ', 'phone' => '07700000033', 'destination' => 'العقبة']);
    writes("رقم الطلب: {$quote->reference}", '9647700000033');
    expect(botAnswer()['text'])->toContain("\nالتسليم إلى: العقبة\nبلدكم: العراق")->not->toContain('العقبة، ');

    $quote = sendsRequest(['country' => 'IRQ', 'phoneCountry' => 'IRQ', 'phone' => '07700000033']);
    writes("رقم الطلب: {$quote->reference}", '9647700000033');
    expect(collect(botSaid())->last()['text'])->toContain("\nبلدكم: العراق")->not->toContain('التسليم إلى');

    // A number from before the change.
    $old = QuoteRequest::factory()->create(['reference' => 'QR-20261227-0001', 'phone_e164' => '+9647700000033']);
    writes("رقم الطلب: {$old->reference}", '9647700000033');
    expect(collect(botSaid())->last()['text'])->toContain('QR-20261227-0001');
});

it('tells someone else nothing about a request, and tells staff that they wrote', function () {
    botIsLive();
    $quote = sendsRequest();

    writes("رقم الطلب: {$quote->reference}", '962790000009');
    $other = botAnswer()['text'];
    expect($other)->not->toContain('شركة الطرق')->not->toContain('500')->and($quote->notes()->sole()->body)->toContain('+962790000009')
        ->and(Contact::sole()->whatsapp_confirmed_at)->toBeNull();

    // Again, or a number that is not there: the same words, and no second note.
    writes("رقم الطلب: {$quote->reference}", '962790000009');
    expect(botAnswer()['text'])->toBe($other);
    writes('رقم الطلب: QR-20200101-9999', '962790000009');
    expect(botAnswer()['text'])->toBe($other)->and($quote->notes()->count())->toBe(1);
});

it('keeps a contact of a request made in the chat, already confirmed', function () {
    botIsLive();
    app(SubmitQuote::class)(['customer_name' => 'سام', 'company' => 'شركة', 'country_iso3' => 'JOR', 'phone_e164' => '+'.CARD_BUYER, 'quantity_mt' => 5], null, null, null, ['name' => 'كبريت'], ProductFamily::Sulfur);

    expect(Contact::sole()->whatsapp_confirmed_at)->not->toBeNull()->and(QuoteRequest::sole()->category->family)->toBe(ProductFamily::Sulfur);
});

it('shows the contacts to sales, with search, filters and Excel', function () {
    sendsRequest(['offers' => true]);
    $sulfur = Contact::factory()->create(['name' => '=1+1']);
    QuoteRequest::factory()->create(['phone_e164' => $sulfur->phone_e164, 'category_id' => ProductCategory::query()->where('slug', 'sulfur')->value('id'), 'product_id' => null]);
    $bitumen = Contact::query()->where('phone_e164', '+'.CARD_BUYER)->sole();

    $this->actingAs(staff('sales'));
    Livewire::test(ManageContacts::class)
        ->assertCanSeeTableRecords([$bitumen, $sulfur])
        ->searchTable('0791234567')->assertCanSeeTableRecords([$bitumen])->assertCanNotSeeTableRecords([$sulfur])->searchTable('')
        ->filterTable('product', $this->grade->category_id)->assertCanSeeTableRecords([$bitumen])->assertCanNotSeeTableRecords([$sulfur])->resetTableFilters()
        ->filterTable('wants_offers_at', true)->assertCanNotSeeTableRecords([$sulfur])->resetTableFilters()
        ->callTableAction('edit', $bitumen, ['name' => 'أحمد', 'wants_offers_at' => false, 'note' => 'اتصل بنا'])->assertHasNoTableActionErrors()
        ->assertTableActionHidden('delete', $bitumen);

    expect($bitumen->refresh())->wants_offers_at->toBeNull()->note->toBe('اتصل بنا')->phone_e164->toBe('+'.CARD_BUYER);

    ob_start();
    ContactExport::download(Contact::query())->sendContent();
    expect(substr((string) ob_get_clean(), 0, 2))->toBe('PK')->and(ContactExport::row($bitumen, 'Asia/Baghdad')[5])->toBe('البيتومين');

    $this->actingAs(staff('editor'))->get(ContactResource::getUrl())->assertForbidden();
});

it('puts a new bot number on the pages at once', function () {
    config(['responsecache.enabled' => true, 'sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => null]);
    $this->get('/ar/quote')->assertOk()->assertSee(__('quote.submit_no_whatsapp'));

    app(BotSettings::class)->fill(['bot_phone_e164' => '+9647700000001'])->save();

    $this->get('/ar/quote')->assertOk()->assertSee(__('quote.submit'));
});

it('finds the country by the time zone of the browser', function () {
    Livewire::test(QuoteForm::class)->call('locate', 'Asia/Amman')->assertSet('phoneCountry', 'JOR')->assertSet('country', 'JOR')
        ->call('locate', 'Asia/Baghdad')->assertSet('country', 'JOR');
    Livewire::test(QuoteForm::class)->call('locate', 'UTC')->assertSet('country', '')->call('locate', 'x')->assertSet('country', '');
});
