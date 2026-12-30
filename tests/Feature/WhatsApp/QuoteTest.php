<?php

/*
 * A quotation request in the chat (ADR 0021): one question in each message. Sending it opens the client's account
 * and gives the code that opens the website with the same number.
 */

use App\Enums\BitumenGrade;
use App\Enums\OrganizationType;
use App\Enums\ProductFamily;
use App\Livewire\Account\SignIn;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Quotes\QuoteMessage;
use App\Settings\SalesSettings;
use App\Support\Countries;
use App\Support\Tons;
use App\WhatsApp\Bot\PackingWords;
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
    taps("quote.family:{$product->category->family->value}", $phone);
    taps('quote.grade:60_70', $phone);
    writes('٥٠٠ طن', $phone);
    taps('quote.packing:'.$product->packingTypes()->first()->key, $phone);
    taps('quote.country:JOR', $phone);
    writes('ميناء العقبة', $phone);
}

it('takes a request in the chat, and opens the account with a code', function () {
    writes('السلام عليكم', CLIENT);
    expect(botAnswer())->text->toBe(welcomeText())->buttons->toContain('buy.quote')->and(User::query()->count())->toBe(0);

    taps('buy.quote', CLIENT);
    expect(botAnswer())->text->toBe(__('bot.quote.product'))->buttons->toBe(['quote.family:bitumen', 'quote.family:sulfur', 'home']);
    taps('quote.family:bitumen', CLIENT);
    expect(botAnswer())->text->toBe(__('bot.quote.standard'))
        ->buttons->toBe(['quote.grade:60_70', 'quote.grade:vg_30', 'quote.grade:pg_64_22', 'quote.grade:50_70', 'quote.grade:any', 'quote.back', 'home']);
    taps('quote.grade:60_70', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.tons'));
    writes('٥٠٠ طن', CLIENT);
    $packing = $this->grade->packingTypes()->first();
    expect(botAnswer())->text->toBe(__('bot.quote.packing'))->buttons->toContain("quote.packing:{$packing->key}");
    taps("quote.packing:{$packing->key}", CLIENT);
    expect(botAnswer())->text->toBe(__('bot.quote.country'))->buttons->toContain('quote.country:JOR');
    taps('quote.country:JOR', CLIENT);
    expect(botAnswer())->text->toBe(__('bot.quote.place'))->buttons->toBe(['quote.later', 'quote.back', 'home']);
    writes('ميناء العقبة', CLIENT);
    expect(botAnswer())->text->toContain('500')->toContain('ميناء العقبة')->toContain(__('bot.quote.consent'))
        ->buttons->toBe(['quote.send', 'quote.back', 'quote.start']);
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
        // WhatsApp has no other button beside a link button, so the page stands in the text and sales keeps its button.
        ->and($sent['buttons'])->toBe(["buy.request:{$quote->reference}", 'human', 'home'])
        ->and($sent['raw']['interactive']['header']['image']['link'])->toEndWith('/bot/logo.png')
        ->and($sent['text'])->toEndWith('/ar/account');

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
        ->and($sent['buttons'])->toBe(['buy.request:'.QuoteRequest::query()->sole()->reference, 'human', 'home'])
        ->and(Organization::query()->count())->toBe(1);
});

it('says what it did not understand and asks again', function () {
    taps('buy.quote', CLIENT);
    writes('شمع', CLIENT);
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.quote.product_wrong')."\n\n".__('bot.quote.product'));
    writes('نريد بتومين', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.standard'));
    writes('PG 68-22', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.standard'));
    taps('quote.grade:any', CLIENT);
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
    expect(botAnswer()['text'])->toContain('1,000')->toContain('المنتج: بيتومين 60/70');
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

it('sells the three products with an empty catalogue, and sales see which', function (ProductFamily $family, string $name, array $packings) {
    sellCrudeOil();
    Product::query()->update(['is_published' => false]);
    taps('buy.quote', CLIENT);
    expect(botAnswer())->text->toBe(__('bot.quote.product'))->buttons->toHaveCount(4);
    taps("quote.family:{$family->value}", CLIENT);
    // Nothing published: only bitumen has a question, about the name of it.
    if ($family === ProductFamily::Bitumen) {
        expect(botAnswer()['text'])->toBe(__('bot.quote.standard'));
        taps('quote.grade:vg_30', CLIENT);
    }

    expect(botAnswer()['text'])->toBe(__('bot.quote.tons'));
    writes('500', CLIENT);
    expect($packing = botAnswer())->text->toBe(__('bot.quote.packing'))->and($packing['buttons'])->toBe([...array_map(fn (string $key): string => "quote.packing:{$key}", $packings), 'quote.back', 'home']);
    taps($packing['buttons'][0], CLIENT);
    taps('quote.country:JOR', CLIENT);
    taps('quote.later', CLIENT);
    expect(collect(botSaid())->last()['text'])->toContain(__('bot.quote.rows.product').": {$name}");
    taps('quote.send', CLIENT);
    writes('شركة تجريبية', CLIENT);
    writes('زبون تجريبي', CLIENT);
    $quote = QuoteRequest::query()->sole();
    expect($quote)->product_id->toBeNull()->and($quote->productName())->toBe($name)
        ->and(QuoteMessage::values($quote)['product'])->toBe($name);
})->with([
    'bitumen' => [ProductFamily::Bitumen, 'بيتومين 60/70 (VG 30)', ['drums_180kg', 'bitubag', 'jumbo_bag_1mt', 'flexitank', 'bulk_truck', 'bulk_vessel']],
    'sulfur' => [ProductFamily::Sulfur, 'كبريت', ['jumbo_bag_1mt', 'bulk_vessel']],
    'crude oil' => [ProductFamily::CrudeOil, 'نفط خام', ['bulk_truck', 'bulk_vessel']],
]);

it('takes another product when they tap an earlier button, and a grade from an old list', function () {
    sellCrudeOil();
    taps('buy.quote', CLIENT);
    taps('quote.family:bitumen', CLIENT);
    taps('quote.grade:pg_64_22', CLIENT);
    taps('quote.family:crude_oil', CLIENT);
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.quote.tons'))
        ->and(WhatsAppConversation::query()->sole()->state['quote'])->family->toBe('crude_oil')->product->toBeNull();

    // Two hours later the draft is gone; what they tap still counts, also a product outside the three.
    $wax = Product::query()->where('slug', 'paraffin-wax')->sole();
    $this->travel(3)->hours();
    taps("quote.product:{$wax->id}", CLIENT);
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.quote.tons'))->and(WhatsAppConversation::query()->sole()->state['quote']['product'])->toBe($wax->id);
    $this->travel(3)->hours();
    taps('quote.family:sulfur', CLIENT);
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.quote.grade', ['product' => 'كبريت']));
    // "Not sure" of a list from before the three products says nothing about which.
    $this->travel(3)->hours();
    taps('quote.product:any', CLIENT);
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.quote.product'));
});

it('does not offer crude oil while it is hidden, also not to who writes it or taps an old button', function (Closure $ask) {
    taps('buy.quote', CLIENT);
    expect(botAnswer()['buttons'])->toBe(['quote.family:bitumen', 'quote.family:sulfur', 'home']);
    $ask();
    expect(collect(botSaid())->last())->text->toContain(__('bot.quote.product'))->buttons->toBe(['quote.family:bitumen', 'quote.family:sulfur', 'home']);
})->with([
    'an old button' => [fn () => taps('quote.family:crude_oil', CLIENT)],
    'its name' => [fn () => writes('نفط خام', CLIENT)],
    'hidden while they were asked' => [function () {
        sellCrudeOil();
        taps('quote.family:crude_oil', CLIENT);
        app(SalesSettings::class)->fill(['products_sold' => ['bitumen', 'sulfur']])->save();
        writes('500', CLIENT);
    }],
]);

it('knows a product by the words people write', function (string $text, ?ProductFamily $family) {
    expect(ProductFamily::named($text))->toBe($family);
})->with([
    ['بتومين', ProductFamily::Bitumen], ['البيتومين 60/70', ProductFamily::Bitumen], ['Asphalt please', ProductFamily::Bitumen], ['我们需要沥青', ProductFamily::Bitumen],
    ['كبريت', ProductFamily::Sulfur], ['sulphur', ProductFamily::Sulfur], ['Сера', ProductFamily::Sulfur], ['Kükürt', ProductFamily::Sulfur],
    ['نفط خام', ProductFamily::CrudeOil], ['النفط الخام', ProductFamily::CrudeOil], ['CRUDE OIL', ProductFamily::CrudeOil], ['ต้องการน้ำมันดิบ', ProductFamily::CrudeOil],
    ['bitumen and sulfur', null], ['wax', null], ['серая краска', null], ['', null],
]);

it('calls our 60/70 as the market of the client does', function (string $phone, string $language, array $first) {
    taps("lang.{$language}", $phone);
    taps('buy.quote', $phone);
    taps('quote.family:bitumen', $phone);
    $rows = collect(botSaid())->last()['raw']['interactive']['action']['sections'][0]['rows'];
    expect($rows[0])->toBe($first)
        // Once each, the names known everywhere among them, and "not sure" after them, then the ways out.
        ->and(array_unique(array_column($rows, 'id')))->toHaveCount(count($rows))
        ->and(array_column($rows, 'id'))->toContain('quote.grade:60_70', 'quote.grade:vg_30', 'quote.grade:pg_64_22', 'quote.grade:50_70')
        ->and(array_column(array_slice($rows, -3), 'title'))->toBe([__('bot.quote.any_grade', [], $language), __('bot.buttons.back', [], $language), __('bot.buttons.home', [], $language)]);

    foreach ($rows as $row) {
        expect(mb_strlen($row['title']))->toBeLessThanOrEqual(24)->and(mb_strlen($row['description'] ?? ''))->toBeLessThanOrEqual(72);
    }
})->with([
    'India in English' => ['919800000001', 'en', ['id' => 'quote.grade:vg_30', 'title' => 'VG 30', 'description' => 'IS 73 · India']],
    'India in Hindi' => ['919800000001', 'hi', ['id' => 'quote.grade:vg_30', 'title' => 'VG 30', 'description' => 'IS 73 · भारत']],
    'China' => ['8613800000001', 'zh', ['id' => 'quote.grade:cn_70', 'title' => 'A级70号沥青', 'description' => 'JTG F40 · 中国']],
    'Chinese from Iraq' => [CLIENT, 'zh', ['id' => 'quote.grade:cn_70', 'title' => 'A级70号沥青', 'description' => 'JTG F40 · 中国']],
    'Chinese from Germany' => ['4915100000001', 'zh', ['id' => 'quote.grade:cn_70', 'title' => 'A级70号沥青', 'description' => 'JTG F40 · 中国']],
    'Turkey' => ['905300000001', 'tr', ['id' => 'quote.grade:50_70', 'title' => 'B 50/70', 'description' => 'EN 12591']],
    'Vietnam' => ['84900000001', 'vi', ['id' => 'quote.grade:tcvn_60_70', 'title' => '60/70', 'description' => 'TCVN 7493 · Việt Nam']],
    'Thailand' => ['66800000001', 'th', ['id' => 'quote.grade:ac_60_70', 'title' => 'AC 60/70', 'description' => 'TIS 851 · ไทย']],
    'Armenia in Russian' => ['37490000001', 'ru', ['id' => 'quote.grade:bnd_50_70', 'title' => 'БНД 50/70', 'description' => 'GOST 33133']],
    'Morocco in French' => ['212600000001', 'fr', ['id' => 'quote.grade:50_70', 'title' => '50/70', 'description' => 'EN 12591']],
    'Bangladesh' => ['8801700000001', 'bn', ['id' => 'quote.grade:60_70', 'title' => '60/70', 'description' => 'ASTM D946']],
]);

it('keeps the grade of the catalogue and the standard they asked for', function () {
    taps('buy.quote', CLIENT);
    // Written at once, without choosing the product first.
    writes('vg30', CLIENT);
    writes('500', CLIENT);
    taps('quote.packing:'.$this->grade->packingTypes()->first()->key, CLIENT);
    taps('quote.country:JOR', CLIENT);
    taps('quote.later', CLIENT);
    taps('quote.send', CLIENT);
    writes('شركة تجريبية', CLIENT);
    writes('زبون تجريبي', CLIENT);
    expect(QuoteRequest::query()->sole())->product_id->toBe($this->grade->id)->productName()->toBe('بيتومين 60/70 (VG 30)')
        ->product_snapshot->toMatchArray(['standard' => 'IS 73', 'grade_code' => '60/70']);
});

it('knows a grade by its name', function (string $text, ?BitumenGrade $grade) {
    expect(BitumenGrade::named($text))->toBe($grade);
})->with([
    ['VG-30', BitumenGrade::Viscosity], ['pg 64-22', BitumenGrade::Performance], ['بيتومين ٦٠/٧٠', BitumenGrade::Astm], ['60-70', BitumenGrade::Astm], ['50/70', BitumenGrade::European],
    ['70号', BitumenGrade::Chinese], ['БНД 50/70', BitumenGrade::Russian], ['AC 60/70', BitumenGrade::Thai], ['PG 68-22', null], ['80/100', null], ['VG 300', null], ['500', null],
]);

it('takes the amount the way merchants write it', function (string $written, string $tons) {
    taps('buy.quote', CLIENT);
    taps('quote.family:bitumen', CLIENT);
    taps('quote.grade:any', CLIENT);
    botSaid();
    writes($written, CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.packing'))
        ->and(WhatsAppConversation::query()->sole()->state['quote']['tons'])->toBe($tons);
})->with([
    ['500 طن متري', '500'], ['٥٠٠ طنّ', '500'], ['500طن', '500'], ['طن 500', '500'], ['حوالي 500 طن', '500'], ['تقريباً ٥٠٠', '500'], ['نحتاج 500 طن بيتومين', '500'], ['500.', '500'],
    ['ألف طن', '1000'], ['الف', '1000'], ['5 آلاف طن', '5000'], ['ألفين طن', '2000'], ['خمسمية طن', '500'], ['خمسمائة طن', '500'], ['طنين', '2'], ['1,000', '1000'], ['1 000 tons', '1000'],
    ['about 500 metric tons', '500'], ['1k', '1000'], ['500 tonnes', '500'], ['500 تەن', '500'], ['500公吨', '500'], ['500.5 mt', '500.5'],
]);

it('never guesses an amount from another measure or from two numbers', function (string $written) {
    expect(Tons::read($written))->toBeNull();
})->with(['500-1000', 'من 500 الى 1000', '500 1000', '500 طن 100', '10 صهاريج', '20 برميل', '2000 كيلو', '2000 kg', '500 متر', '500 طن شهرياً', '12,50', '1.000', '0', '-5', '99999999', 'طن', '?']);

it('takes a packing that is written, and says so when it does not know it', function () {
    taps('buy.quote', CLIENT);
    taps('quote.family:bitumen', CLIENT);
    taps('quote.grade:any', CLIENT);
    writes('500', CLIENT);
    botSaid();
    writes('صندوق', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.packing_wrong')."\n\n".__('bot.quote.packing'));
    writes('بالبراميل', CLIENT);
    expect(botAnswer()['text'])->toBe(__('bot.quote.country'))
        ->and(WhatsAppConversation::query()->sole()->state['quote']['packing'])->toBe('drums_180kg');
});

it('knows a packing by its words, only among those that are offered', function (string $written, array $offered, ?string $key) {
    expect(PackingWords::find($written, PackingType::byKey()->toBase()->only($offered)))->toBe($key);
})->with([
    ['Drums', ['drums_180kg', 'bitubag'], 'drums_180kg'], ['تنكر', ['drums_180kg', 'bulk_truck'], 'bulk_truck'], ['اكياس', ['bitubag', 'bulk_truck'], 'bitubag'],
    ['اكياس', ['bitubag', 'jumbo_bag_1mt'], null], ['bulk', ['bulk_truck', 'bulk_vessel'], null], ['براميل', ['bitubag', 'flexitank'], null], ['براميل 180 كغم', ['drums_180kg', 'bitubag'], 'drums_180kg'],
]);
