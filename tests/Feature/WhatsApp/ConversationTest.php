<?php

use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Enums\MessageStatus;
use App\Models\Driver;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Settings\BotSettings;
use App\Settings\SalesSettings;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    openWhatsAppBot();
});

function support(?string $phone, string $hours = ''): void
{
    $settings = app(BotSettings::class);
    $settings->support_phone_e164 = $phone;
    $settings->support_hours = $hours;
    $settings->save();
}

it('sends whoever asks for a person to the company\'s number', function (Closure $ask) {
    support('+9647800000009', 'كل يوم 9 إلى 9');
    $ask();
    $answer = botAnswer();
    expect($answer['raw']['interactive']['type'])->toBe('cta_url')
        ->and($answer['raw']['interactive']['action']['parameters']['url'])->toStartWith('https://wa.me/9647800000009?text=')
        ->and($answer['text'])->toContain('كل يوم 9 إلى 9')
        ->and(WhatsAppConversation::query()->sole()->needs_person_at)->not->toBeNull();
})->with([
    'the button' => [fn () => taps('human')],
    'the word' => [fn () => writes('اريد احچي وية موظف')],
    'a voice message' => [fn () => fromWhatsApp(['type' => 'audio', 'audio' => ['id' => 'a']])],
]);

it('sends someone new to sales first, then to the drivers\' number, and promises an answer without any', function () {
    support('+9647800000009');
    $sales = app(SalesSettings::class);
    $sales->whatsapp_number_e164 = '+9647800000008';
    $sales->save();
    taps('human');
    expect(botAnswer()['raw']['interactive']['action']['parameters']['url'])->toContain('9647800000008');

    $sales->whatsapp_number_e164 = null;
    $sales->save();
    taps('human');
    expect(botAnswer()['raw']['interactive']['action']['parameters']['url'])->toContain('9647800000009');

    support(null);
    taps('human');
    expect(botAnswer())->text->toContain(__('bot.help.buyer.no_number'))->and(WhatsAppConversation::query()->sole()->needs_person_at)->not->toBeNull();
});

it('repeats the step twice, then offers a person', function () {
    support('+9647800000009');
    writes('هلا');
    writes('شكو ماكو');
    writes('ها');
    expect(array_column(botSaid(), 'text'))->sequence(
        fn ($text) => $text->toBe(welcomeText()),
        fn ($text) => $text->toBe(welcomeText()),
        fn ($text) => $text->toContain(__('bot.help.buyer.unclear')),
    );
    taps('menu');
    expect(botAnswer())->text->toBe(welcomeText())->and(WhatsAppConversation::query()->sole()->misses)->toBe(0);
});

it('stops answering a phone that writes without end', function () {
    config(['sarh.whatsapp.per_chat_10_minutes' => 3]);
    foreach (range(1, 6) as $i) {
        taps('menu');
    }
    expect(botSaid())->toHaveCount(3)->and(WhatsAppMessage::query()->where('status', MessageStatus::Received)->count())->toBe(0);
    $this->travel(11)->minutes();
    taps('menu');
    expect(botSaid())->toHaveCount(1);
});

it('checks who holds the phone after six months of silence', function () {
    support('+9647800000009');
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $driver->user->update(['phone_e164' => '+9647700000001']);
    $driver->privateDetails->update(['national_id' => '100000004321']);
    writes('هلا');
    expect(botAnswer())->text->toBe(__('bot.approved_idle'));

    $this->travel(7)->months();
    taps('reg.papers');
    expect(botAnswer())->text->toBe(__('bot.owner.ask'));
    writes('1111');
    expect(botAnswer())->text->toBe(__('bot.owner.wrong'));
    writes('٤٣٢١');
    expect(botAnswer())->text->toBe(__('bot.approved_idle'));

    $this->travel(7)->months();
    foreach (['هلا', '1', '2', '3', '4321'] as $try) {
        writes($try);
    }
    $said = array_column(botSaid(), 'text');
    expect($said[3])->toContain(__('bot.help.owner'))->and($said[4])->toContain(__('bot.help.owner'))
        ->and(WhatsAppMessage::query()->pluck('body')->filter()->implode(' '))->not->toContain('4321');
});

it('opens no file for staff or a suspended driver', function () {
    $staff = staff();
    $staff->update(['phone_e164' => '+9647700000001']);
    writes('هلا');
    expect(botAnswer())->text->toContain(__('bot.help.asked'))->and(Driver::query()->count())->toBe(0);

    $driver = Driver::factory()->complete(DriverStatus::Suspended)->create();
    $driver->user->update(['phone_e164' => '+9647700000002']);
    writes('هلا', '9647700000002');
    sendsPhoto('9647700000002');
    taps('reg.papers', '9647700000002');
    foreach (botSaid() as $said) {
        expect($said['text'])->toContain(__('bot.help.suspended'));
    }
});

it('asks someone with a hidden number to share it, then goes on', function () {
    fromWhatsApp(['type' => 'text', 'text' => ['body' => 'هلا'], 'from_user_id' => 'IQ.100'], '');
    // They have just written, so a normal message with WhatsApp's own button does: no approved template is needed.
    expect(botAnswer()['raw'])->interactive->toBe(['type' => 'request_contact_info', 'body' => ['text' => __('bot.share_phone')], 'action' => ['name' => 'request_contact_info']])
        ->recipient->toBe('IQ.100')->not->toHaveKey('to');

    // Someone else's contact card proves nothing.
    fromWhatsApp(['type' => 'contacts', 'from_user_id' => 'IQ.100', 'contacts' => [['phones' => [['wa_id' => '9647700000005']]]]], '');
    expect(botAnswer()['raw']['interactive']['type'])->toBe('request_contact_info')->and(WhatsAppConversation::query()->sole()->phone_e164)->toBeNull();

    fromWhatsApp(['type' => 'contacts', 'from_user_id' => 'IQ.100', 'contacts' => [['origin' => 'contact_request', 'phones' => [['wa_id' => '9647700000001']]]]], '');
    expect($welcome = botAnswer())->text->toBe(welcomeText())->and($welcome['raw']['to'])->toBe('+9647700000001');

    taps('buy.driver');
    botSaid();
    fromWhatsApp(['type' => 'image', 'image' => ['id' => 'photo-1'], 'from_user_id' => 'IQ.100'], '');
    expect(botAnswer())->text->toStartWith(__('bot.check'))
        ->and(User::query()->where('phone_e164', '+9647700000001')->exists())->toBeTrue()
        ->and(WhatsAppConversation::query()->count())->toBe(1);
});

it('joins the chat of a hidden number to the phone\'s own', function () {
    sendsPhoto();
    fromWhatsApp(['type' => 'text', 'text' => ['body' => 'هلا'], 'from_user_id' => 'IQ.100'], '');
    botSaid();
    fromWhatsApp(['type' => 'contacts', 'from_user_id' => 'IQ.100', 'contacts' => [['origin' => 'contact_request', 'phones' => [['wa_id' => '9647700000001']]]]], '');
    expect(botAnswer())->text->toStartWith(__('bot.check'));
    expect(WhatsAppConversation::query()->sole())->whatsapp_user_id->toBe('IQ.100')->phone_e164->toBe('+9647700000001')
        ->and(WhatsAppMessage::query()->where('status', MessageStatus::Received)->count())->toBe(0);
});

it('never leaves a driver in silence when something breaks', function () {
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out.'.Str::ulid()]]]), 'graph.facebook.com/*/photo-*' => Http::response([], 500)]);
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.sorry'))->buttons->toBe(['menu', 'human'])
        ->and(WhatsAppMessage::query()->where('direction', 'in')->latest('id')->first()->status)->toBe(MessageStatus::Failed);
});

it('forgets the chat with the account', function () {
    sendsPhoto();
    app(ReviewDriver::class)->delete(Driver::query()->sole());
    expect(WhatsAppConversation::query()->count())->toBe(0)->and(WhatsAppMessage::query()->count())->toBe(0);
});

it('keeps a request for a person until staff have dealt with it', function () {
    support(null);
    taps('human');
    writes('شكرا');
    expect(WhatsAppConversation::query()->sole()->needs_person_at)->not->toBeNull();
});

it('starts again after a person was offered, and after a quiet day', function () {
    support('+9647800000009');
    foreach (range(1, 4) as $i) {
        writes('ها');
    }
    $said = array_column(botSaid(), 'text');
    expect($said[2])->toContain(__('bot.help.buyer.unclear'))->and($said[3])->toBe(welcomeText());

    writes('ها');
    $this->travel(1)->days();
    writes('هلا');
    expect(collect(botSaid())->last()['text'])->toBe(welcomeText());
});

it('tells a suspended person why', function () {
    $user = User::factory()->create(['phone_e164' => '+9647700000001', 'suspended_at' => now()]);
    writes('هلا');
    expect(botAnswer()['text'])->toContain(__('bot.help.suspended'))->and($user->driver()->exists())->toBeFalse();
});

it('never sends someone who wants a person back to the bot', function () {
    support('+9647800000009');
    $settings = app(BotSettings::class);
    $settings->bot_phone_e164 = '+9647800000009';
    $settings->save();
    taps('human');
    expect(botAnswer()['text'])->toContain(__('bot.help.buyer.no_number'));
});

it('hears a request for a person from someone it cannot answer', function () {
    config(['sarh.whatsapp.per_chat_10_minutes' => 1]);
    writes('هلا');
    taps('human');
    expect(botSaid())->toHaveCount(1)->and(WhatsAppConversation::query()->sole()->needs_person_at)->not->toBeNull();
});
