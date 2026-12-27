<?php

use App\Models\Driver;
use App\Models\Load;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Settings\BotSettings;
use App\Settings\SalesSettings;

// The welcome by country, and the language of the chat (ADR 0022).

const IRAQ = '9647700000031';
const SYRIA = '963944000031';
const JORDAN = '962790000031';
const GERMANY = '4915100000031';

beforeEach(function () {
    openWhatsAppBot();
    demoCatalogue();
});

function chatLocale(): ?string
{
    return WhatsAppConversation::query()->sole()->locale;
}

function albumPhoto(string $photo, string $phone): void
{
    fromWhatsApp(['type' => 'image', 'image' => ['id' => $photo, 'mime_type' => 'image/jpeg']], $phone, "wamid.{$photo}");
}

// Who may register ----------------------------------------------------------------

it('offers registration to Iraqi and Syrian numbers only, after the price request', function (string $phone, string $locale, array $buttons) {
    taps('menu', $phone);
    expect(botAnswer())->text->toStartWith(__('bot.welcome', [], $locale))->text->not->toContain('استمارة')->buttons->toBe($buttons);
})->with([
    'Iraq' => [IRAQ, 'ar', ['buy.quote', 'buy.driver', 'human']],
    'Syria' => [SYRIA, 'ar', ['buy.quote', 'buy.driver', 'human']],
    'Jordan' => [JORDAN, 'ar', ['buy.quote', 'guide.order', 'lang.list']],
    'the Emirates' => ['971500000031', 'ar', ['buy.quote', 'guide.order', 'lang.list']],
    'Germany' => [GERMANY, 'en', ['buy.quote', 'guide.order', 'lang.list']],
    'Turkey' => ['905300000031', 'en', ['buy.quote', 'guide.order', 'lang.list']],
]);

it('names the choice as registering a new driver', function () {
    writes('هلا', IRAQ);
    expect(botAnswer()['raw']['interactive']['action']['buttons'][1]['reply']['title'])->toBe('تسجيل سائق جديد');
});

it('still registers a driver from elsewhere who came from a load', function () {
    $load = Load::factory()->open()->create();
    writes("أريد النقلة {$load->id}", JORDAN);
    botSaid();
    taps("load.take:{$load->id}", JORDAN);
    botSaid();
    albumPhoto('photo-1', JORDAN);
    expect(Driver::query()->count())->toBe(1);
});

// A photo before anything was chosen ------------------------------------------------

it('asks what a first photo is, and reads it only after a yes', function () {
    albumPhoto('photo-1', IRAQ);
    expect($asked = botAnswer())->text->toBe(__('bot.is_form'))->buttons->toHaveCount(3)->and(User::query()->count())->toBe(0);

    taps($asked['buttons'][0], IRAQ);
    expect(botAnswer()['text'])->toStartWith(__('bot.check'))->and(Driver::query()->count())->toBe(1);
});

it('asks once for a whole album, then takes the other photos as papers', function () {
    foreach (['photo-1', 'photo-2', 'photo-3'] as $photo) {
        albumPhoto($photo, IRAQ);
    }
    $asked = botAnswer();
    taps($asked['buttons'][0], IRAQ);
    expect(Driver::query()->count())->toBe(1)
        ->and(array_values(WhatsAppConversation::query()->sole()->state['photos']))->toBe(['photo-2', 'photo-3']);
});

it('sends a photo from another country to sales, without opening a file', function () {
    $sales = app(SalesSettings::class);
    $sales->whatsapp_number_e164 = '+9647800000008';
    $sales->save();
    $bot = app(BotSettings::class);
    $bot->support_phone_e164 = '+9647800000009';
    $bot->save();
    albumPhoto('photo-1', JORDAN);
    expect(botAnswer()['raw']['interactive']['action']['parameters']['url'])->toContain('9647800000008')->and(User::query()->count())->toBe(0);
});

// The language ----------------------------------------------------------------------

it('follows the language the client writes in', function () {
    writes('Hello, I need a quotation', IRAQ);
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'en'))->and(chatLocale())->toBe('en');
    writes('السلام عليكم', IRAQ);
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'ar'))->and(chatLocale())->toBe('ar');
    writes('مرحبا', IRAQ);
    writes('What is the price?', IRAQ);
    expect(collect(botSaid())->last()['text'])->toStartWith(__('bot.welcome', [], 'en'));
});

it('answers Arabic in Arabic from any country', function () {
    writes('السلام عليكم', GERMANY);
    expect(botAnswer()['text'])->toBe(__('bot.welcome', [], 'ar'));
});

it('learns nothing from words that both sides use', function (string $text) {
    writes($text, IRAQ);
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'ar'))->and(chatLocale())->toBeNull();
})->with(['hi', 'ok', 'SH-2612-0001', '👍', 'bitumen 60/70', '؟؟']);

it('changes the language when asked, with a word or a button', function () {
    writes('English', IRAQ);
    expect(botAnswer()['text'])->toBe(__('bot.welcome', [], 'en')."\n\n".__('bot.guide.offer', [], 'en')."\n\n".__('bot.factory.offer', [], 'en')."\n\n".__('bot.other_language', [], 'en'));
    writes('عربي', IRAQ);
    expect(botAnswer()['text'])->toBe(welcomeText());
    taps('lang.en', IRAQ);
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'en'))->and(chatLocale())->toBe('en');
});

it('keeps the language through a request, whatever the answers are written in', function () {
    taps('lang.en', JORDAN);
    taps('buy.quote', JORDAN);
    $products = botSaid()[1]['buttons'];
    taps($products[0], JORDAN);
    writes('100 طن', JORDAN);
    expect(chatLocale())->toBe('en');
});

it('changes the language in the middle of a request and repeats the question', function () {
    taps('buy.quote', JORDAN);
    taps(botAnswer()['buttons'][0], JORDAN);
    $question = botAnswer()['text'];
    writes('English', JORDAN);
    $english = botAnswer()['text'];
    writes('عربي', JORDAN);
    expect($english)->not->toBe($question)->not->toMatch('/\p{Arabic}{3}/u')->and(botAnswer()['text'])->toBe($question);
});

it('prefers the language of the chat to that of the account, and leaves the account alone', function () {
    $user = User::factory()->create(['phone_e164' => '+'.GERMANY, 'locale' => 'ar']);
    writes('ok', GERMANY);
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'ar'));
    writes('I need a price', GERMANY);
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'en'))->and($user->refresh()->locale)->toBe('ar');
});

it('knows the country of a hidden number, and keeps its language when the number comes', function () {
    fromWhatsApp(['type' => 'text', 'text' => ['body' => 'ok'], 'from_user_id' => 'DE.100'], '');
    expect(botAnswer()['text'])->toBe(__('bot.share_phone', [], 'en'));

    writes('ok', IRAQ);
    fromWhatsApp(['type' => 'text', 'text' => ['body' => 'Hello, I need a price'], 'from_user_id' => 'IQ.100'], '');
    botSaid();
    fromWhatsApp(['type' => 'contacts', 'from_user_id' => 'IQ.100', 'contacts' => [['origin' => 'contact_request', 'phones' => [['wa_id' => IRAQ]]]]], '');
    expect(botAnswer()['text'])->toStartWith(__('bot.welcome', [], 'en'))
        ->and(WhatsAppConversation::query()->where('phone_e164', '+'.IRAQ)->sole()->locale)->toBe('en');
});

it('puts the client\'s own country first', function (string $phone, string $first) {
    taps('buy.quote', $phone);
    taps(botAnswer()['buttons'][0], $phone);
    taps('quote.grade:any', $phone);
    writes('100', $phone);
    $packing = collect(botSaid())->last()['buttons'][0];
    taps($packing, $phone);
    $countries = botAnswer()['buttons'];
    expect($countries[0])->toBe("quote.country:{$first}")->and(array_unique($countries))->toBe($countries);
})->with(['Jordan' => [JORDAN, 'JOR'], 'Germany' => [GERMANY, 'DEU']]);
