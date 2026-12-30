<?php

/*
 * Ways out of every question, the menu abroad, and the number of an offer (ADR 0027).
 */

use App\Models\QuoteRequest;
use App\Settings\SalesSettings;
use App\WhatsApp\Bot\Language;

const BUYER_ABROAD = '66810000031';
const BUYER_AT_HOME = '9647700000031';

beforeEach(function () {
    openWhatsAppBot();
    $this->grade = demoCatalogue();
});

/** The text of the last message. */
function lastText(): string
{
    return collect(botSaid())->last()['text'];
}

function requestsInChat(string $phone): QuoteRequest
{
    foreach (['buy.quote', 'quote.family:bitumen', 'quote.grade:60_70'] as $button) {
        taps($button, $phone);
    }

    writes('500', $phone);
    taps('quote.packing:'.test()->grade->packingTypes()->first()->key, $phone);
    taps('quote.country:JOR', $phone);
    taps('quote.later', $phone);
    taps('quote.send', $phone);
    writes('Test Trading', $phone);
    writes('Test Buyer', $phone);

    return QuoteRequest::query()->latest('id')->firstOrFail();
}

it('offers sales abroad only once there is a request', function () {
    writes('hi', BUYER_ABROAD);
    expect(botAnswer()['buttons'])->toBe(['buy.quote', 'lang.list']);
    requestsInChat(BUYER_ABROAD);

    foreach (botSaid() as $i => $said) {
        expect(in_array('human', $said['buttons'], true))->toBe($i === 9, "message {$i}");
    }

    taps('home', BUYER_ABROAD);
    expect(botAnswer()['buttons'])->toBe(['buy.request:'.QuoteRequest::query()->sole()->reference, 'buy.quote', 'human', 'lang.list']);
});

it('still brings whoever writes for help to a person, with the way back', function () {
    writes('help', BUYER_ABROAD);
    expect(botAnswer()['text'])->toContain(__('bot.help.buyer.menu', [], 'en'));
    writes('menu', BUYER_ABROAD);
    expect(botAnswer()['text'])->toBe(__('bot.welcome', [], 'en'));
});

it('numbers a request by the country of the phone', function (string $phone, string $number) {
    expect(requestsInChat($phone)->reference)->toBe('SO-'.now('Asia/Baghdad')->format('Ymd').'-'.$number);
    // Their own number brings the request back, a number of someone else does not.
    botSaid();
    writes(QuoteRequest::query()->sole()->reference, $phone);
    expect(lastText())->toContain($number);
    writes(QuoteRequest::query()->sole()->reference, '9647700000099');
    expect(lastText())->not->toContain($number);
})->with([
    'Thailand goes on after the register' => [BUYER_ABROAD, 'THA-000003-O'],
    'Iraq' => [BUYER_AT_HOME, 'IRQ-000001-O'],
    'India' => ['919800000031', 'IND-000001-O'],
    'the United States' => ['12025550131', 'USA-000001-O'],
    'Canada' => ['16135550131', 'CAN-000001-O'],
    'Russia' => ['79160000031', 'RUS-000001-O'],
    'Kazakhstan' => ['77010000031', 'KAZ-000001-O'],
    // A satellite phone has no country: where the delivery goes, after the register.
    'no country' => ['881612345678', 'JOR-000005-O'],
]);

it('goes on after a serial that staff gave by hand', function () {
    app(SalesSettings::class)->fill(['serials_used' => ['THA' => 7]])->save();
    expect(requestsInChat(BUYER_ABROAD)->reference)->toEndWith('-THA-000008-O');
    $this->travel(2)->days();
    expect(requestsInChat(BUYER_ABROAD)->reference)->toEndWith('-THA-000009-O');
});

it('goes back one question at a time, to the main menu', function (Closure $back) {
    taps('buy.quote', BUYER_AT_HOME);
    taps('quote.family:bitumen', BUYER_AT_HOME);
    taps('quote.grade:vg_30', BUYER_AT_HOME);
    writes('500', BUYER_AT_HOME);
    taps('quote.packing:'.$this->grade->packingTypes()->first()->key, BUYER_AT_HOME);
    taps('quote.country:JOR', BUYER_AT_HOME);
    writes('ميناء العقبة', BUYER_AT_HOME);
    taps('quote.send', BUYER_AT_HOME);
    writes('شركة تجريبية', BUYER_AT_HOME);
    expect(lastText())->toBe(__('bot.quote.name'));

    $back();
    expect(lastText())->toBe(__('bot.quote.company'));
    $back();
    expect(lastText())->toStartWith(__('bot.quote.check'))->toContain('ميناء العقبة', '500', 'VG 30');

    foreach (['place', 'country', 'packing', 'tons', 'standard', 'product'] as $question) {
        $back();
        expect(lastText())->toBe(__("bot.quote.{$question}"));
    }

    $back();
    expect(lastText())->toBe(welcomeText())->and(QuoteRequest::query()->count())->toBe(0);
})->with(['the button' => [fn () => taps('quote.back', BUYER_AT_HOME)], 'the word' => [fn () => writes('رجوع', BUYER_AT_HOME)], 'in English' => [fn () => writes('Back', BUYER_AT_HOME)]]);

it('takes the new answer after going back, and keeps the others', function () {
    taps('buy.quote', BUYER_AT_HOME);
    taps('quote.family:bitumen', BUYER_AT_HOME);
    taps('quote.grade:60_70', BUYER_AT_HOME);
    writes('500', BUYER_AT_HOME);
    taps('quote.back', BUYER_AT_HOME);
    writes('750', BUYER_AT_HOME);
    taps('quote.packing:'.$this->grade->packingTypes()->first()->key, BUYER_AT_HOME);
    taps('quote.country:JOR', BUYER_AT_HOME);
    taps('quote.later', BUYER_AT_HOME);
    expect(lastText())->toContain('750')->not->toContain('500');

    // Another product from an earlier message: its own question comes, and back from there is the first one.
    taps('quote.family:sulfur', BUYER_AT_HOME);
    expect(lastText())->toBe(__('bot.quote.grade', ['product' => 'كبريت']));
    taps('quote.back', BUYER_AT_HOME);
    expect(lastText())->toBe(__('bot.quote.product'));
});

it('leaves a request for the main menu', function (Closure $leave) {
    taps('buy.quote', BUYER_AT_HOME);
    taps('quote.family:bitumen', BUYER_AT_HOME);
    botSaid();
    $leave();
    expect(botAnswer()['text'])->toBe(welcomeText());
    // The next text is no answer, and an old "back" is the menu too.
    writes('60/70', BUYER_AT_HOME);
    expect(botAnswer()['text'])->toBe(welcomeText());
    taps('quote.back', BUYER_AT_HOME);
    expect(botAnswer()['text'])->toBe(welcomeText());
})->with(['the button' => [fn () => taps('home', BUYER_AT_HOME)], 'the word' => [fn () => writes('القائمة', BUYER_AT_HOME)]]);

it('knows the words in every language, as its own texts tell them', function (string $language) {
    taps("lang.{$language}", BUYER_ABROAD);
    taps('buy.quote', BUYER_ABROAD);
    taps('quote.family:bitumen', BUYER_ABROAD);
    $word = fn (string $key): string => preg_match('/\*(.+)\*/u', __($key, [], $language), $found) ? $found[1] : '';

    // Back from the list of languages is the question they were at, not the one before it.
    taps('lang.list', BUYER_ABROAD);
    expect(lastText())->toContain(__('bot.write_back', [], $language));
    writes($word('bot.write_back'), BUYER_ABROAD);
    expect(lastText())->toBe(__('bot.quote.standard', [], $language));
    writes($word('bot.write_back'), BUYER_ABROAD);
    expect(lastText())->toBe(__('bot.quote.product', [], $language));
    writes($word('bot.help.buyer.menu'), BUYER_ABROAD);
    expect(lastText())->toBe(__('bot.welcome', [], $language));
})->with(array_keys(Language::ALL));

it('brings a driver back from the form and from a question about their work', function () {
    taps('buy.driver', BUYER_AT_HOME);
    taps('reg.blank', BUYER_AT_HOME);
    expect(botSaid()[1]['buttons'])->toBe(['menu']);
    taps('menu', BUYER_AT_HOME);
    expect(lastText())->toBe(__('bot.form'));
    taps('home', BUYER_AT_HOME);
    expect(lastText())->toBe(welcomeText());

    sendsPhoto('9647700000032');
    foreach (['reg.right', 'reg.body:tank', 'reg.carry:all'] as $button) {
        taps($button, '9647700000032');
    }
    expect(lastText())->toBe(__('bot.goes'));
    taps('reg.back', '9647700000032');
    expect(lastText())->toBe(__('bot.carries'));
    writes('رجوع', '9647700000032');
    expect(botAnswer())->text->toBe(__('bot.body'))->buttons->toBe(['reg.body:tank', 'reg.body:flatbed']);
});

it('goes from the summary to a row and back', function () {
    sendsPhoto(BUYER_AT_HOME);
    taps('reg.wrong', BUYER_AT_HOME);
    taps('reg.fix:make', BUYER_AT_HOME);
    expect(collect(botSaid())->last()['buttons'])->toContain('reg.wrong');
    taps('reg.wrong', BUYER_AT_HOME);
    expect(collect(botSaid())->last())->text->toBe(__('bot.which_row'))->buttons->toContain('menu');
    taps('menu', BUYER_AT_HOME);
    expect(lastText())->toStartWith(__('bot.check'));
});

it('forgets the named paper on the way back to the list of papers', function () {
    sendsPhoto(BUYER_AT_HOME);
    foreach (['reg.right', 'reg.body:tank', 'reg.carry:all', 'reg.go:both', 'reg.papers', 'reg.paper:passport'] as $button) {
        taps($button, BUYER_AT_HOME);
    }
    expect(collect(botSaid())->last()['buttons'])->toBe(['reg.papers']);
    taps('reg.papers', BUYER_AT_HOME);
    botSaid();
    sendsPhoto(BUYER_AT_HOME, 'photo-2');
    expect(lastText())->toBe(__('bot.which_paper'));
});
