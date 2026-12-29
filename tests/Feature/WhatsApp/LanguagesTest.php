<?php

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\WhatsApp\Bot\Language;
use App\WhatsApp\Reply;

// The languages that only buyers in the bot have (ADR 0023).

const ABROAD = '8613800000031';
const KURDISTAN = '9647500000031';

beforeEach(function () {
    openWhatsAppBot();
    $this->grade = demoCatalogue();
    config(['sarh.features.client_portal' => true]);
});

it('greets in English and shows the other languages when asked', function (Closure $ask) {
    writes('hi', ABROAD);
    expect(botAnswer())->text->toBe(__('bot.welcome', [], 'en'))->buttons->toBe(['buy.quote', 'guide.order', 'lang.list']);
    $ask();
    expect($list = botAnswer())->text->toBe(__('bot.choose_language', [], 'en')."\n\n".__('bot.write_back', [], 'en'))->buttons->toBe(array_map(fn (string $code): string => "lang.{$code}", array_values(array_diff(array_keys(Language::ALL), ['ckb']))))
        ->and($list['raw']['interactive']['action']['sections'][0]['rows'][4])->toBe(['id' => 'lang.zh', 'title' => '中文', 'description' => 'Chinese']);
})->with(['the button' => [fn () => taps('lang.list', ABROAD)], 'the word' => [fn () => writes('Language', ABROAD)]]);

it('takes a request to its end in every language, and saves English', function (string $language) {
    taps("lang.{$language}", ABROAD);
    expect(botAnswer())->text->toBe(__('bot.welcome', [], $language))->buttons->toBe(['buy.quote', 'guide.order', 'lang.list']);

    taps('buy.quote', ABROAD);
    taps('quote.family:bitumen', ABROAD);
    taps('quote.grade:60_70', ABROAD);
    writes('500', ABROAD);
    taps('quote.packing:'.$this->grade->packingTypes()->first()->key, ABROAD);
    taps('quote.country:CHN', ABROAD);
    writes('Test port', ABROAD);
    $answers = botSaid();
    $said = array_column($answers, 'text');
    expect(array_column($answers[0]['raw']['interactive']['action']['buttons'], 'reply'))->toBe([
        ['id' => 'quote.family:bitumen', 'title' => __('bot.families.bitumen', [], $language)],
        ['id' => 'quote.family:sulfur', 'title' => __('bot.families.sulfur', [], $language)],
        ['id' => 'home', 'title' => __('bot.buttons.home', [], $language)],
    ])->and($said[1])->toBe(__('bot.quote.standard', [], $language));
    array_splice($said, 1, 1);
    expect(array_slice($said, 0, 5))->toBe(array_map(fn (string $key) => __("bot.quote.{$key}", [], $language), ['product', 'tons', 'packing', 'country', 'place']))
        ->and($said[5])->toStartWith(__('bot.quote.check', [], $language))->toContain(Locale::getDisplayRegion('-CN', $language))->toContain('500 '.__('ui.units.mt', [], $language));

    taps('quote.send', ABROAD);
    writes('Test Trading', ABROAD);
    writes('Test Buyer', ABROAD);
    $quote = QuoteRequest::query()->sole();
    $sent = collect(botSaid())->last();
    expect($sent['text'])->toStartWith(__('bot.quote.sent', ['reference' => $quote->reference], $language))
        ->toEndWith(__('bot.buttons.account', [], $language).":\n".url('/en/account'))
        ->and($sent['buttons'])->toBe(['human', 'buy.requests', 'home'])->and($quote->reference)->toMatch('/^SO-\d{8}-CHN-000001-O$/')
        ->and($quote->locale)->toBe('en')->and($quote->product_snapshot['name'])->toBe('Bitumen 60/70')
        ->and(User::query()->where('phone_e164', '+'.ABROAD)->sole()->locale)->toBe('en')
        ->and(app()->getLocale())->toBe('ar')->and(app('translator')->getLocale())->toBe('ar');

    // The account is English, the chat stays in their language.
    writes('hi', ABROAD);
    expect(botAnswer()['text'])->toContain($quote->reference)->toContain(__('account.status.new', [], $language))->toStartWith(__('bot.buyer.requests', [], $language));
})->with(array_keys(array_diff_key(Language::ALL, ['ar' => 1, 'en' => 1])));

it('follows what the client writes', function (string $text, ?string $language) {
    writes($text, ABROAD);
    botSaid();
    expect(WhatsAppConversation::query()->sole()->locale)->toBe($language);
})->with([
    ['你好，我们需要沥青报价', 'zh'], ['नमस्ते, हमें बिटुमेन चाहिए', 'hi'], ['Merhaba, bitüm fiyatı alabilir miyim?', 'tr'], ['Xin chào, tôi cần báo giá nhựa đường', 'vi'],
    ['আমাদের বিটুমিন দরকার', 'bn'], ['Здравствуйте, нужна цена на битум', 'ru'], ['Bonjour, nous cherchons du bitume', 'fr'], ['สวัสดีครับ ต้องการราคายางมะตอย', 'th'],
    ['Hello, can you send the price?', 'en'], ['السلام عليكم', 'ar'], ['سڵاو، پێویستمان بە قیرە', 'ckb'], ['سلاو', 'ckb'], ['نحتاج إلى سعر القير، والسلام', 'ar'], ['ビチューメンの価格', null], ['ok', null], ['bitumen 60/70', null],
    // By the name of the language alone.
    ['中文', 'zh'], ['Türkçe', 'tr'], ['french', 'fr'], ['русский', 'ru'], ['کوردی', 'ckb'], ['كردي', 'ckb'], ['Kurdish', 'ckb'],
    // The accents sent apart.
    [Normalizer::normalize('Xin chào', Normalizer::FORM_D), 'vi'],
]);

it('reads numbers and countries as they write them', function (string $language, string $tons, string $country) {
    taps("lang.{$language}", ABROAD);
    taps('buy.quote', ABROAD);
    taps('quote.family:bitumen', ABROAD);
    taps('quote.grade:60_70', ABROAD);
    writes($tons, ABROAD);
    taps('quote.packing:'.$this->grade->packingTypes()->first()->key, ABROAD);
    writes($country, ABROAD);
    expect(WhatsAppConversation::query()->sole()->state['quote'])->tons->toBe('500')->step->toBe('place');
})->with([
    ['zh', '５００吨', '中国'], ['hi', '५०० टन', 'भारत'], ['tr', '500 ton', 'türkiye'], ['vi', '500 tấn', 'trung quoc'], ['bn', '৫০০ টন', 'বাংলাদেশ'], ['ru', '500 тонн', 'грузия'], ['fr', '500 tonnes', 'maroc'], ['th', '๕๐๐ ตัน', 'ไทย'], ['ckb', '٥٠٠ تەن', 'عێراق'], ['ckb', '500 تۆن', 'کوردستان'],
    // English works in all of them.
    ['zh', '500 tons', 'China'],
]);

it('shows a merchant their truck in their language', function (string $language, string $day) {
    $this->travelTo('2026-12-20 10:00');
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Approved]);
    $person = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+'.ABROAD, 'locale' => 'en']);
    $person->forceFill(['phone_verified_at' => now()])->save();
    $company->users()->attach($person);
    $order = Order::factory()->create(['merchant_id' => $company->id, 'product_id' => $this->grade->id]);
    $trip = Shipment::factory()->driven(ShipmentStatus::InTransit)->create(['order_id' => $order->id, 'product_id' => $this->grade->id, 'destination_site_id' => $order->destination_site_id, 'expected_on' => '2026-12-25']);
    taps("lang.{$language}", ABROAD);
    botSaid();
    taps("buy.truck:{$trip->tracking_no}", ABROAD);
    expect(botAnswer()['text'])->toContain(__('partners.truck.number', [], $language))->toContain(__('shipments.status.in_transit', [], $language))
        ->toContain($day)->toContain('/en/account/');
})->with([['zh', '12月25日'], ['ru', '25 декабря'], ['fr', '25 décembre'], ['en', '25 December'], ['ckb', '25 کانونی یەکەم']]);

it('saves a product without a grade in English, whatever they read', function () {
    sellCrudeOil();
    taps('lang.zh', ABROAD);
    taps('buy.quote', ABROAD);
    writes('原油', ABROAD);
    writes('500', ABROAD);
    taps('quote.packing:bulk_vessel', ABROAD);
    taps('quote.country:CHN', ABROAD);
    taps('quote.later', ABROAD);
    expect(collect(botSaid())->last()['text'])->toContain('原油');
    taps('quote.send', ABROAD);
    writes('Test Trading', ABROAD);
    writes('Test Buyer', ABROAD);
    expect(QuoteRequest::query()->sole()->productName())->toBe('Crude oil');
});

// Kurdish, for clients in Iraq (ADR 0034) --------------------------------------------

it('offers Kurdish to Iraqi numbers, in a list that is still full', function () {
    writes('Language', KURDISTAN);
    $rows = botAnswer()['raw']['interactive']['action']['sections'][0]['rows'];
    expect($rows)->toHaveCount(Reply::MAX_ROWS)->and(array_column($rows, 'id'))->not->toContain('lang.th')->and($rows[2])->toBe(['id' => 'lang.ckb', 'title' => 'کوردی', 'description' => 'Kurdish']);
    writes('ไทย', KURDISTAN);
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'th'));
});

it('says in the Iraqi welcome how to get English, Kurdish and the others, with the same three buttons', function (string $asks, string $language, array $words) {
    writes($asks, KURDISTAN);
    $answer = botAnswer();
    expect($answer['text'])->toBe(implode("\n\n", array_map(fn (string $key) => __($key, [], $language), ['bot.welcome', 'bot.guide.offer', 'bot.factory.offer', 'bot.other_language'])))->toContain(...$words)
        ->and($answer['buttons'])->toBe(['buy.quote', 'buy.driver', 'human'])
        ->and(array_column(array_column($answer['raw']['interactive']['action']['buttons'], 'reply'), 'title'))->toBe(array_map(fn (string $key) => __("bot.buttons.{$key}", [], $language), ['quote', 'register', 'sales']));
})->with([['hi', 'ar', ['*English*', '*کوردی*', '*Language*']], ['English', 'en', ['*عربي*', '*کوردی*', '*Language*']], ['کوردی', 'ckb', ['*عربي*', '*English*', '*Language*']]]);

it('takes a Kurdish driver and a factory on in Arabic, not in English', function () {
    config(['sarh.features.driver_app' => true]);
    writes('کوردی', KURDISTAN);
    taps('buy.driver', KURDISTAN);
    expect(botSaid()[1]['text'])->toBe(__('bot.form', [], 'ar'));
    sendsPhoto(KURDISTAN);
    expect(User::query()->where('phone_e164', '+'.KURDISTAN)->sole()->locale)->toBe('ar');
    botSaid();

    writes('کوردی', '9647500000032');
    writes('کارگە', '9647500000032');
    expect(botSaid()[1]['text'])->toBe(__('bot.factory.name', [], 'ar'))->and(app('translator')->getFallback())->toBe(config('app.fallback_locale'));
});
