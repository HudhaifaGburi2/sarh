<?php

/*
 * A quotation request in the chat (ADR 0021): one question in each message. Sending it opens the client's account
 * and gives the code that opens the website with the same number.
 */

use App\Enums\OrganizationType;
use App\Livewire\Account\SignIn;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Support\Countries;
use Livewire\Livewire;

const CLIENT = '9647700000021';

beforeEach(function () {
    openWhatsAppBot();
    $this->grade = demoCatalogue();
});

/** Up to the check: what they want, how much, how packed and where to. */
function asksForPrice(Product $product, string $phone = CLIENT): void
{
    taps('buy.quote', $phone);
    taps("quote.product:{$product->id}", $phone);
    writes('٥٠٠ طن', $phone);
    taps('quote.packing:'.$product->packingTypes()->first()->key, $phone);
    taps('quote.country:JOR', $phone);
    writes('ميناء العقبة', $phone);
}

it('takes a request in the chat, and opens the account with a code', function () {
    writes('السلام عليكم', CLIENT);
    expect(botAnswer())->text->toBe(__('bot.welcome'))->buttons->toContain('buy.quote')->and(User::query()->count())->toBe(0);

    taps('buy.quote', CLIENT);
    expect($products = botAnswer())->text->toBe(__('bot.quote.product'))
        ->and($products['buttons'])->toContain('quote.product:other')->and(count($products['buttons']))->toBeLessThanOrEqual(10);
    taps("quote.product:{$this->grade->id}", CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.tons'));
    writes('٥٠٠ طن', CLIENT);
    $packing = $this->grade->packingTypes()->first();
    expect(botAnswer())->text->toBe(__('bot.quote.packing'))->buttons->toContain("quote.packing:{$packing->key}");
    taps("quote.packing:{$packing->key}", CLIENT);
    expect(botAnswer())->text->toBe(__('bot.quote.country'))->buttons->toContain('quote.country:JOR');
    taps('quote.country:JOR', CLIENT);
    expect(botAnswer())->text->toBe(__('bot.quote.place'))->buttons->toBe(['quote.later']);
    writes('ميناء العقبة', CLIENT);
    expect(botAnswer())->text->toContain('500')->toContain('ميناء العقبة')->toContain(__('bot.quote.consent'))
        ->buttons->toBe(['quote.send', 'quote.start', 'human']);
    taps('quote.send', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.company'))->and(QuoteRequest::query()->count())->toBe(0)->and(User::query()->count())->toBe(0);
    writes('شركة تجريبية', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.name'));
    writes('زبون تجريبي', CLIENT);
    $sent = botAnswer();

    $quote = QuoteRequest::query()->sole();
    $user = User::query()->where('phone_e164', '+'.CLIENT)->sole();
    $company = Organization::query()->sole();
    expect($quote)->customer_name->toBe('زبون تجريبي')->company->toBe('شركة تجريبية')->country_iso3->toBe('JOR')
        ->destination_port->toBe('ميناء العقبة')->phone_e164->toBe('+'.CLIENT)->product_id->toBe($this->grade->id)
        ->utm_source->toBe('whatsapp')->organization_id->toBe($company->id)
        ->and((float) $quote->quantity_mt)->toBe(500.0)
        ->and($company)->type->toBe(OrganizationType::Merchant)->name->toBe('شركة تجريبية')
        ->and($user)->name->toBe('زبون تجريبي')->last_login_at->toBeNull()->phone_verified_at->not->toBeNull()
        ->and($company->users()->sole()->is($user))->toBeTrue()
        ->and(Driver::query()->count())->toBe(0);

    // One message: the request, the account and the code, under the logo.
    expect($sent['text'])->toContain($quote->reference)->toContain(chatCode($sent['text']))
        ->and($sent['raw']['interactive']['type'])->toBe('cta_url')
        ->and($sent['raw']['interactive']['header']['image']['link'])->toEndWith('/bot/logo.png')
        ->and($sent['raw']['interactive']['action']['parameters']['url'])->toEndWith('/ar/account');

    // The names and the code are not kept in the log of the chat.
    $log = WhatsAppMessage::query()->pluck('body')->implode("\n");
    expect($log)->not->toContain('زبون تجريبي')->not->toContain('شركة تجريبية')->not->toContain(chatCode($sent['text']));
});

it('opens the account page with the code of the chat', function () {
    $this->refreshApplicationWithLocale('ar');
    openWhatsAppBot();
    config(['sarh.phone_login.channel' => 'chat']);
    botSettings(['bot_phone_e164' => '+9647800000008']);
    asksForPrice(demoCatalogue());
    taps('quote.send', CLIENT);
    writes('شركة تجريبية', CLIENT);
    writes('زبون تجريبي', CLIENT);
    $code = chatCode(collect(botSaid())->last()['text']);

    // Typing the phone on the page sends nothing, and the code they have still works.
    Livewire::test(SignIn::class)->set('phone', '0770 000 0021')->call('sendCode')->assertHasNoErrors()->assertSet('wasSent', false)
        ->assertSeeHtml('wa.me/9647800000008')->set('code', $code)->call('verify')->assertRedirect(route('account'));
    expect(botSaid())->toBe([]);
    $this->assertAuthenticatedAs(User::query()->where('phone_e164', '+'.CLIENT)->sole());
});

it('asks a client it knows for neither the company nor the name', function () {
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'name' => 'شركة معروفة']);
    $user = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+'.CLIENT, 'name' => 'زبون معروف', 'locale' => 'ar']);
    $user->forceFill(['phone_verified_at' => now(), 'last_login_at' => now()])->save();
    $company->users()->attach($user);

    asksForPrice($this->grade);
    botSaid();
    taps('quote.send', CLIENT);
    $sent = botAnswer();
    expect(QuoteRequest::query()->sole())->company->toBe('شركة معروفة')->customer_name->toBe('زبون معروف')->organization_id->toBe($company->id)
        // They have signed in before: no code they did not ask for.
        ->and($sent['text'])->toBe(__('bot.quote.sent', ['reference' => QuoteRequest::query()->sole()->reference]))
        ->and($sent['buttons'])->toBe(['buy.requests', 'human'])
        ->and(Organization::query()->count())->toBe(1);
});

it('says what it did not understand and asks again', function () {
    taps('buy.quote', CLIENT);
    writes('بيتومين', CLIENT);
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.quote.product'));
    taps('quote.product:other', CLIENT);
    botSaid();

    foreach (['كثير', '0', '-5', '99999999'] as $wrong) {
        writes($wrong, CLIENT);
        expect(botAnswer()['text'])->toBe(__('bot.quote.tons_wrong')."\n\n".__('bot.quote.tons'));
    }

    writes('1,000 tons', CLIENT);
    expect($packing = botAnswer())->text->toBe(__('bot.quote.packing'));
    // An answer to another question changes nothing.
    taps('quote.send', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.packing'));
    taps($packing['buttons'][0], CLIENT);
    botSaid();
    writes('بلاد غير موجودة', CLIENT);
    expect(botAnswer()['text'])->toStartWith(__('bot.quote.country_wrong'));
    writes('تركيا', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.place'));
    taps('quote.later', CLIENT);
    expect(botAnswer()['text'])->toContain('1,000')->toContain(__('account.general_request'));
    expect(QuoteRequest::query()->count())->toBe(0);
});

it('finds a country by its name in Arabic and English', function (string $name, ?string $code) {
    expect(Countries::find($name))->toBe($code);
})->with([['الأردن', 'JOR'], ['الاردن', 'JOR'], ['Jordan', 'JOR'], ['turkey', 'TUR'], ['تركيا', 'TUR'], ['UAE', 'ARE'], ['سورية', 'SYR'], ['كردستان', 'IRQ'], ['xyz', null], ['', null]]);

it('forgets a half-written request when they turn to something else', function () {
    asksForPrice($this->grade);
    botSaid();
    taps('buy.driver', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.form'))->and(WhatsAppConversation::query()->sole()->state['quote'] ?? null)->toBeNull();

    // And after two hours.
    taps('buy.quote', CLIENT);
    $this->travel(3)->hours();
    botSaid();
    writes('500', CLIENT);
    expect(botAnswer()['text'])->not->toContain(__('bot.quote.tons'));
});

it('takes five requests a day from one phone, then a person goes on', function () {
    foreach (range(1, 5) as $nth) {
        asksForPrice($this->grade);
        taps('quote.send', CLIENT);

        if ($nth === 1) {
            writes('شركة تجريبية', CLIENT);
            writes('زبون تجريبي', CLIENT);
        }

        $this->travel(11)->minutes();
    }

    botSaid();
    taps('buy.quote', CLIENT);
    expect(botAnswer()['text'])->toStartWith(__('bot.help.many_quotes'))->and(QuoteRequest::query()->count())->toBe(5);
    taps('quote.send', CLIENT);
    expect(QuoteRequest::query()->count())->toBe(5);

    // Another phone is not held up, and tomorrow they can ask again.
    botSaid();
    taps('buy.quote', '9647700000022');
    expect(botAnswer()['text'])->toBe(__('bot.quote.product'));
    $this->travel(1)->days();
    taps('buy.quote', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.product'));
});
