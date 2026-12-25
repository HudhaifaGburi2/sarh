<?php

/*
 * The code for the website and the driver app, given in the chat (ADR 0021): WhatsApp has proved the number.
 */

use App\Enums\DriverStatus;
use App\Livewire\Account\SignIn;
use App\Models\Driver;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const ASKER = '+9647700000001';

beforeEach(function () {
    openWhatsAppBot();
});

it('opens a driver\'s account with their papers, and the code signs them in to the app', function () {
    sendsPhoto();
    taps('reg.right');
    botSaid();
    taps('reg.go:both');
    $said = botAnswer();
    $code = chatCode($said['text']);
    expect($said['text'])->toStartWith(__('bot.submitted'))
        ->and($said['raw']['interactive']['action']['parameters']['url'])->toEndWith('/driver')
        ->and(WhatsAppMessage::query()->get()->map(fn (WhatsAppMessage $message) => [$message->body, $message->payload])->toJson(JSON_UNESCAPED_UNICODE))->not->toContain($code)
        ->and(OtpChallenge::query()->sole())->channel->toBe('chat')->code_hash->not->toContain($code);

    $this->postJson('/api/v1/auth/verify', ['phone' => '0770 000 0001', 'code' => $code])
        ->assertSuccessful()->assertJsonPath('data.status', 'submitted');
    $this->assertAuthenticatedAs(Driver::query()->sole()->user);

    // Once only.
    $this->postJson('/api/v1/auth/verify', ['phone' => ASKER, 'code' => $code])->assertUnprocessable();
});

it('gives a code to whoever asks for one, also to someone new', function (string $words) {
    writes($words);
    $code = chatCode(botAnswer()['text']);
    expect(User::query()->count())->toBe(0);
    $this->postJson('/api/v1/auth/verify', ['phone' => ASKER, 'code' => $code])->assertSuccessful();
    expect(User::query()->sole()->phone_e164)->toBe(ASKER);
})->with(['رمز', 'رمز الدخول', 'code', 'Sign-in code']);

it('gives a driver a code with one tap', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $driver->user->update(['phone_e164' => ASKER, 'locale' => 'ar']);
    writes('هلا');
    expect(botAnswer()['buttons'])->toContain('code.new');
    taps('code.new');
    expect($said = botAnswer())->and(chatCode($said['text']))->toMatch('/^\d{6}$/')
        ->and($said['raw']['interactive']['action']['parameters']['url'])->toEndWith('/driver');
});

it('gives one code a minute and five an hour, whatever is typed on the pages', function () {
    // Someone else types this phone on the page until it is refused.
    foreach (range(1, 6) as $_) {
        $this->postJson('/api/v1/auth/otp', ['phone' => ASKER], ['Accept-Language' => 'ar']);
        $this->travel(61)->seconds();
    }

    $this->postJson('/api/v1/auth/otp', ['phone' => ASKER], ['Accept-Language' => 'ar'])->assertUnprocessable();
    botSaid();

    foreach (range(1, 5) as $_) {
        writes('رمز');
        expect(chatCode(botAnswer()['text']))->toMatch('/^\d{6}$/');
        writes('رمز');
        expect(botAnswer()['text'])->toBe(__('bot.code.wait'));
        $this->travel(61)->seconds();
    }

    writes('رمز');
    expect(botAnswer()['text'])->toBe(__('bot.code.wait'))->and(OtpChallenge::query()->where('channel', 'chat')->count())->toBe(5);
});

it('forgets a code after ten minutes, and the old one when a new one comes', function () {
    writes('رمز');
    $first = chatCode(botAnswer()['text']);
    $this->travel(2)->minutes();
    writes('رمز');
    $second = chatCode(botAnswer()['text']);

    if ($first !== $second) {
        $this->postJson('/api/v1/auth/verify', ['phone' => ASKER, 'code' => $first])->assertUnprocessable();
    }

    $this->travel(11)->minutes();
    $this->postJson('/api/v1/auth/verify', ['phone' => ASKER, 'code' => $second])->assertUnprocessable();
});

it('never gives a code to staff or to a suspended account', function (string $who) {
    $user = $who === 'staff' ? staff('admin') : User::factory()->create(['email' => null, 'password' => null]);
    $user->forceFill(['phone_e164' => ASKER, 'suspended_at' => $who === 'staff' ? null : now()])->save();
    writes('رمز');
    taps('code.new');
    expect(OtpChallenge::query()->count())->toBe(0)->and(collect(botSaid())->pluck('text')->implode(' '))->not->toMatch('/\d{6}/');
})->with(['staff', 'suspended']);

it('says nothing about codes while the pages are closed', function () {
    config(['sarh.features.driver_app' => false, 'sarh.features.client_portal' => false]);
    writes('رمز');
    expect(botAnswer()['text'])->toBe(__('bot.welcome'))->and(OtpChallenge::query()->count())->toBe(0);
});

it('sends nothing from the pages when the chat gives the codes', function () {
    config(['sarh.phone_login.channel' => 'chat']);
    $this->postJson('/api/v1/auth/otp', ['phone' => ASKER])->assertUnprocessable();

    botSettings(['bot_phone_e164' => '+9647800000008']);
    $this->postJson('/api/v1/auth/otp', ['phone' => ASKER])->assertAccepted()->assertJson(['phone' => ASKER, 'sent' => false, 'expires_in' => 600, 'resend_in' => 0]);
    expect(botSaid())->toBe([])->and(OtpChallenge::query()->count())->toBe(0);
    $this->get('/driver')->assertOk()->assertSee('wa.me/9647800000008');
});

it('goes on in the chat when Meta refuses the template', function () {
    $this->refreshApplicationWithLocale('ar');
    openWhatsAppBot();
    botSettings(['bot_phone_e164' => '+9647800000008']);
    Exceptions::fake();
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 132001]], 404)]);
    Livewire::test(SignIn::class)->set('phone', ASKER)->call('sendCode')->assertHasNoErrors()
        ->assertSet('wasSent', false)->assertSee(__('account.code_chat'))->assertSeeHtml('wa.me/9647800000008');
    Exceptions::assertReportedCount(1);
});

it('stops answering everyone at the ceiling of the hour, and tells the team once', function () {
    config(['sarh.whatsapp.per_hour_total' => 3]);
    Exceptions::fake();

    foreach (range(1, 6) as $nth) {
        writes('هلا', '964770000010'.$nth);
    }

    expect(botSaid())->toHaveCount(3);
    Exceptions::assertReportedCount(1);
    $this->travel(61)->minutes();
    writes('هلا');
    expect(botSaid())->toHaveCount(1);
});
