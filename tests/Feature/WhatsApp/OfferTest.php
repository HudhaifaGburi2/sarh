<?php

/* A request by its number in the chat, and the price staff send for it from the admin (ADR 0035). */

use App\Enums\Incoterm;
use App\Enums\MessageStatus;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\QuoteStatus;
use App\Filament\Pages\ManageSalesSettings;
use App\Filament\Resources\QuoteRequests\Pages\ViewQuoteRequest;
use App\Filament\Resources\QuoteRequests\RelationManagers\OffersRelationManager;
use App\Livewire\Account\Requests;
use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteOffer;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Quotes\SendOffer;
use App\Settings\SalesSettings;
use App\WhatsApp\Bot\Language;
use App\WhatsApp\Reply;
use App\WhatsApp\Template;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const PRICED = '962790000077';

beforeEach(function () {
    $this->travelTo('2027-03-10 09:00:00');
    openWhatsAppBot();
    config(['sarh.features.client_portal' => true]);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/** A request from the chat, numbered as an offer. */
function asked(array $with = []): QuoteRequest
{
    return QuoteRequest::factory()->create([
        'reference' => 'SO-20270310-JOR-000005-O', 'phone_e164' => '+'.PRICED, 'customer_name' => 'زبون تجريبي', 'company' => 'شركة تجريبية', 'country_iso3' => 'JOR',
        'destination_port' => 'Aqaba', 'quantity_mt' => 500, 'incoterm' => null, 'payment_terms' => null, 'source_url' => null, ...$with,
    ]);
}

/** What staff type in "Send the price". */
function price(array $with = []): array
{
    return ['price_per_ton' => '430.50', 'currency' => 'USD', 'quantity_mt' => '500', 'valid_until' => '2027-03-17', 'incoterm' => Incoterm::Cpt->value, 'place' => 'Aqaba', 'payment_terms' => 'tt_advance', 'note' => null, ...$with];
}

function sendsPrice(QuoteRequest $quote, array $with = []): mixed
{
    test()->actingAs(operator('sales'));

    return Livewire::test(ViewQuoteRequest::class, ['record' => $quote->getRouteKey()])->callAction('offer', price($with));
}

// By its number ------------------------------------------------------------------

it('opens a request by its number, however it is typed', function (string $typed) {
    $quote = asked();
    writes($typed, PRICED);
    expect(botAnswer())->text->toStartWith('*'.__('bot.buttons.follow')."*\n{$quote->reference}\n")->toContain(__('account.status.new'))->toContain('500')->toContain('Aqaba')->toContain(__('bot.buyer.preparing'))
        ->buttons->toBe(['human', 'buy.requests', 'home']);
})->with(['SO-20270310-JOR-000005-O', 'so-20270310-jor-000005-o', 'وين صار طلبي SO 20270310 JOR 000005 O', 'SO–٢٠٢٧٠٣١٠–JOR–٠٠٠٠٠٥–O', 'SO-20270310-JOR-000005-O-R1']);

it('lists the requests and opens the one that is chosen', function () {
    $quote = asked();
    asked(['reference' => 'SO-20270310-JOR-000006-O', 'status' => QuoteStatus::Lost]);
    writes('مرحبا', PRICED);
    $list = botAnswer();
    expect($list['buttons'])->toBe(['buy.request:SO-20270310-JOR-000006-O', "buy.request:{$quote->reference}", 'buy.quote', 'human', 'lang.list'])
        ->and($list['raw']['interactive']['action']['sections'][0]['rows'][1]['title'])->toBe($quote->reference);
    taps("buy.request:{$quote->reference}", PRICED);
    expect(botAnswer()['text'])->toContain($quote->reference);
});

it('shows a request and its price to nobody else', function () {
    $quote = asked();
    sendsPrice($quote);
    asked(['reference' => 'SO-20270310-IRQ-000001-O', 'phone_e164' => '+9647700000088']);
    botSaid();
    taps("buy.request:{$quote->reference}", '9647700000088');
    expect(botAnswer()['text'])->not->toContain('430')->not->toContain($quote->reference);
    writes($quote->reference, '9647700000088');
    expect(botAnswer()['text'])->not->toContain('430')->not->toContain('Aqaba');
});

it('shows a colleague the request, without proving the number that sent it', function () {
    $quote = asked();
    writes('مرحبا', PRICED);
    $colleague = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+962790000078', 'locale' => 'ar']);
    $colleague->forceFill(['phone_verified_at' => now()])->save();
    $quote->refresh()->organization->users()->attach($colleague);
    botSaid();
    writes($quote->reference, '962790000078');
    expect(botAnswer()['text'])->toContain($quote->reference)->and($quote->notes()->count())->toBe(0)->and($quote->refresh()->whatsapp_opened_at)->toBeNull();
});

// The price -----------------------------------------------------------------------

it('brings the price to an open chat, and keeps it behind the number', function () {
    $quote = asked();
    writes('مرحبا', PRICED);
    botSaid();
    sendsPrice($quote, ['price_per_ton' => '٤٣٠٫٥', 'note' => 'السعر يشمل النقل'])->assertHasNoActionErrors()->assertNotified(__('quote.admin.offer.done.now', ['number' => $quote->reference]));

    $told = botAnswer();
    expect($told['text'])->toContain($quote->reference)->toContain('430.50 USD')->toContain('215,250 USD')->toContain('CPT Aqaba')->toContain('السعر يشمل النقل')->toContain('17')->not->toContain('{')
        ->and($told['buttons'])->toBe(['human', 'buy.requests', 'home'])
        ->and($quote->refresh()->status)->toBe(QuoteStatus::OfferSent)
        ->and($offer = QuoteOffer::query()->sole())->body->toBe($told['text'])->price_per_ton->toBe('430.50')
        ->and($offer->message()->status)->toBe(MessageStatus::Sent);

    writes($quote->reference, PRICED);
    expect(botAnswer()['text'])->toBe($told['text']);

    // What was sent does not change with the template.
    app(SalesSettings::class)->fill(['offer_template_ar' => 'نص آخر {price}'])->save();
    writes($quote->reference, PRICED);
    expect(botAnswer()['text'])->toBe($told['text']);

    $this->travel(8)->days();
    writes($quote->reference, PRICED);
    expect(botAnswer()['text'])->toEndWith(__('bot.buyer.expired'));
});

it('sends a notice with a button when the chat is closed', function () {
    $quote = asked();
    writes('مرحبا', PRICED);
    botSaid();
    $this->travel(2)->days();
    sendsPrice($quote)->assertNotified(__('quote.admin.offer.done.notice', ['number' => $quote->reference]));

    $notice = botAnswer()['raw']['template'];
    expect($notice['name'])->toBe(Template::OfferReady->value)->and(json_encode($notice))->toContain("buy.request:{$quote->reference}")->not->toContain('430');
    taps("buy.request:{$quote->reference}", PRICED);
    expect(botAnswer()['text'])->toContain('430.50 USD');
});

it('leaves it to a person when the client never wrote to the bot', function () {
    $quote = asked();
    sendsPrice($quote)->assertNotified(__('quote.admin.offer.done.person', ['number' => $quote->reference]));
    Http::assertNothingSent();
    $offer = QuoteOffer::query()->sole();
    expect($offer->message())->toBeNull()->and($quote->refresh()->status)->toBe(QuoteStatus::OfferSent);

    Livewire::test(OffersRelationManager::class, ['ownerRecord' => $quote, 'pageClass' => ViewQuoteRequest::class])
        ->assertCanSeeTableRecords([$offer])->assertSee('430.50 USD')->assertSee(__('quote.admin.offer.states.by_hand'))
        ->assertTableActionHasUrl('by_hand', 'https://wa.me/'.PRICED.'?text='.rawurlencode($offer->body), $offer);

    // Writing later, they find it.
    writes($quote->reference, PRICED);
    expect(botAnswer()['text'])->toBe($offer->body);
});

it('numbers a new price as a revision and shows only the last one', function () {
    $quote = asked();
    writes('مرحبا', PRICED);
    sendsPrice($quote);
    sendsPrice($quote, ['price_per_ton' => '420', 'quantity_mt' => '1,000']);
    expect(collect(botSaid())->last()['text'])->toContain("{$quote->reference}-R1")->toContain('420 USD')->toContain('420,000 USD');
    writes($quote->reference, PRICED);
    expect(botAnswer()['text'])->toContain('420 USD')->not->toContain('430');
    expect($quote->offers()->pluck('revision')->all())->toBe([1, 0]);
});

it('refuses a price that is no number, a day that has passed, and a request that is an order', function () {
    $quote = asked();
    foreach (['0', '-5', 'abc', '12,50'] as $wrong) {
        sendsPrice($quote, ['price_per_ton' => $wrong])->assertHasActionErrors(['price_per_ton']);
    }
    sendsPrice($quote, ['valid_until' => '2027-03-09'])->assertHasActionErrors(['valid_until']);
    expect(QuoteOffer::query()->count())->toBe(0);

    Order::factory()->create(['quote_request_id' => $quote->id]);
    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])->assertActionHidden('offer');
    expect(refusal(fn () => app(SendOffer::class)($quote, price(), 'ar', operator('sales'))))->not->toBeNull()->and(QuoteOffer::query()->count())->toBe(0);
});

it('is only for those who answer requests', function () {
    $quote = asked();
    $this->actingAs(operator('editor'));
    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])->assertForbidden();
});

it('writes the price in every language of the buyers', function (string $language) {
    $quote = asked(['locale' => $language === 'ar' ? 'ar' : 'en']);
    writes('hi', PRICED);
    taps("lang.{$language}", PRICED);
    botSaid();
    sendsPrice($quote);
    $told = botAnswer();
    expect($told['text'])->toContain($quote->reference)->toContain('430.50 USD')->toContain('215,250 USD')->toContain('2027')->toContain(__('quote.payment.tt_advance', [], $language))->not->toContain('{')->not->toContain('quote.')
        ->and($told['raw']['interactive']['action']['buttons'][1]['reply']['title'])->toBe(__('bot.buttons.requests', [], $language))
        ->and(QuoteOffer::query()->sole()->language)->toBe($language);
    preg_match_all('/\{(\w+)\}/', __('quote.offer', [], $language), $has);
    preg_match_all('/\{(\w+)\}/', __('quote.offer', [], 'en'), $wants);
    expect($has[1])->toEqualCanonicalizing($wants[1]);
})->with(array_keys(Language::ALL));

it('puts a long price under a list, so that nothing is cut', function () {
    $quote = asked();
    writes('مرحبا', PRICED);
    app(SalesSettings::class)->fill(['offer_template_ar' => str_repeat("شرط من شروط العرض\n", 80).'{price}'])->save();
    botSaid();
    sendsPrice($quote);
    expect($told = botAnswer())->text->toEndWith('430.50 USD')->and(mb_strlen($told['text']))->toBeGreaterThan(Reply::TEXT)->and($told['raw']['interactive']['type'])->toBe('list');
});

it('edits the text of the price in the settings', function () {
    $this->actingAs(operator('owner'));
    Livewire::test(ManageSalesSettings::class)->assertSee(__('quote.settings.offers'))->assertSee('500,000 USD')
        ->fillForm(['offer_template_en' => 'Our price: {price}'])->call('save')->assertHasNoFormErrors();
    writes('hello', PRICED);
    taps('lang.en', PRICED);
    botSaid();
    sendsPrice(asked());
    expect(botAnswer()['text'])->toBe('Our price: 430.50 USD');
});

it('shows the price in the account on the website', function () {
    $this->refreshApplicationWithLocale('ar');
    openWhatsAppBot();
    config(['sarh.features.client_portal' => true]);
    $quote = asked();
    app(SendOffer::class)($quote, price(), 'ar', staff('sales'));
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Approved]);
    $quote->forceFill(['organization_id' => $company->id])->save();
    asPartner($company);
    Livewire::test(Requests::class, ['company' => $company])->assertSee('430.50 USD')->assertSee('215,250 USD');
});

it('fills the order from the price', function () {
    $quote = asked();
    sendsPrice($quote, ['quantity_mt' => '750']);
    $this->actingAs(operator('owner'));
    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])->mountAction('order')->assertActionDataSet(['quantity_kg' => '750', 'incoterm' => Incoterm::Cpt]);
});
