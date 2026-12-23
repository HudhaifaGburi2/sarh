<?php

use App\Models\Driver;
use App\Models\OtpChallenge;
use App\Models\User;
use App\PhoneLogin\LogOtpChannel;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

const PHONE = '+9647700000001';

beforeEach(fn () => openPhoneLogin());

it('sends a code on WhatsApp and signs the driver in with it', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '٠٧٧٠ ٠٠٠ ٠٠٠١'], ['Accept-Language' => 'ar'])
        ->assertAccepted()->assertJson(['phone' => PHONE, 'expires_in' => 300, 'resend_in' => 60]);

    Http::assertSent(function ($request) {
        $template = $request['template'];

        return $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['to'] === PHONE
            && $template['language']['code'] === 'ar'
            && $template['components'][0]['parameters'] === $template['components'][1]['parameters']
            && preg_match('/^\d{6}$/', $template['components'][0]['parameters'][0]['text']);
    });

    expect(User::query()->where('phone_e164', PHONE)->exists())->toBeFalse()
        ->and(OtpChallenge::sole()->code_hash)->not->toContain(sentCode());

    $this->postJson('/api/v1/auth/verify', ['phone' => PHONE, 'code' => sentCode()])
        ->assertSuccessful()->assertJsonPath('data.status', 'draft');

    $user = User::query()->where('phone_e164', PHONE)->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->phone_verified_at)->not->toBeNull()
        ->and($user->remember_token)->not->toBeEmpty()
        ->and($user->isStaff())->toBeFalse();
});

it('remembers a phone after its session has ended, and never opens it with a password', function () {
    $user = User::factory()->create(['email' => 'driver@example.test', 'password' => null, 'phone_e164' => PHONE]);
    $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertAccepted();
    $cookie = $this->postJson('/api/v1/auth/verify', ['phone' => PHONE, 'code' => sentCode()])->assertSuccessful()->getCookie(auth('web')->getRecallerName());

    $this->flushSession();
    app('auth')->forgetGuards();
    $this->withCookie($cookie->getName(), $cookie->getValue())->withCredentials()->getJson('/api/v1/me')->assertSuccessful();
    $this->assertAuthenticatedAs($user);

    app('auth')->forgetGuards();
    expect(auth('web')->validate(['email' => 'driver@example.test', 'password' => '']))->toBeFalse();
});

it('accepts a code once, for five minutes and five attempts', function () {
    $ask = function (): string {
        $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertAccepted();

        return sentCode();
    };
    $try = fn (string $code) => $this->postJson('/api/v1/auth/verify', ['phone' => PHONE, 'code' => $code]);
    $wrong = fn (string $code): string => $code === '000000' ? '111111' : '000000';

    $code = $ask();
    $try($code)->assertSuccessful();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->assertGuest();
    $try($code)->assertJsonValidationErrors('code');

    $this->travel(2)->minutes();
    $code = $ask();
    foreach (range(1, 5) as $i) {
        $try($wrong($code))->assertJsonValidationErrors('code');
    }
    $try($code)->assertJsonValidationErrors('code');

    $this->travel(2)->minutes();
    $code = $ask();
    $this->travel(6)->minutes();
    $try($code)->assertJsonValidationErrors('code');
    $this->assertGuest();
});

it('limits how often codes are sent', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertAccepted();
    $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertJsonValidationErrors('phone');

    foreach (range(1, 4) as $i) {
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertAccepted();
    }

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertJsonValidationErrors('phone');
    Http::assertSentCount(5);
});

it('never opens a staff or a suspended account with a phone', function (Closure $account) {
    $account();
    $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertAccepted();
    $this->postJson('/api/v1/auth/verify', ['phone' => PHONE, 'code' => sentCode()])->assertJsonValidationErrors('code');
    $this->assertGuest();
})->with([
    'staff' => [fn () => staff('admin')->update(['phone_e164' => PHONE])],
    'suspended' => [fn () => User::factory()->create(['phone_e164' => PHONE])->forceFill(['suspended_at' => now()])->save()],
]);

it('signs out a driver suspended while signed in, and ignores staff', function () {
    $driver = Driver::factory()->create();
    $this->actingAs($driver->user)->getJson('/api/v1/me')->assertOk();
    $driver->user->forceFill(['suspended_at' => now()])->save();
    $this->getJson('/api/v1/me')->assertForbidden();
    $this->assertGuest();

    $this->actingAs(staff('admin'))->getJson('/api/v1/me')->assertUnauthorized();
});

it('says so when WhatsApp refuses the message', function () {
    Http::swap(new Factory);
    Http::fake(['*' => Http::response(['error' => ['code' => 131026, 'type' => 'OAuthException']], 400)]);
    $this->postJson('/api/v1/auth/otp', ['phone' => PHONE], ['Accept-Language' => 'en'])
        ->assertJsonValidationErrors(['phone' => __('account.errors.not_sent', [], 'en')]);
});

it('stays closed without a ready channel, and never logs codes in production', function () {
    config(['sarh.whatsapp.token' => null]);
    $this->postJson('/api/v1/auth/otp', ['phone' => PHONE])->assertJsonValidationErrors('phone');

    config(['sarh.phone_login.channel' => 'log']);
    expect(app(LogOtpChannel::class)->isReady())->toBeTrue();
    app()['env'] = 'production';
    expect(app(LogOtpChannel::class)->isReady())->toBeFalse();
});
