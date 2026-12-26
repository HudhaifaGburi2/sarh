<?php

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Livewire\Account\GivePhone;
use App\Livewire\Account\SignIn;
use App\Merchants\MerchantAccount;
use App\Models\LinkedIdentity;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Orders\OrderFromQuote;
use App\Partners\Partners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    openPhoneLogin();
    openGoogle();
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
    openGoogle();
});

const GIVEN = '+9647701110001';

function openGoogle(): void
{
    config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
}

/** Somebody comes back from Google's page. */
function backFromGoogle(string $subject = 'g-1', string $name = 'علي التجريبي', ?string $email = 'person@example.com')
{
    Socialite::fake('google', GoogleUser::fake(['id' => $subject, 'name' => $name, 'email' => $email]));

    return test()->get('/auth/google/callback');
}

it('offers Google first and the code second, and hides Google without its keys', function () {
    $this->get(route('account'))->assertOk()->assertSeeInOrder([__('register.sign_in.google'), __('account.send'), __('register.sign_in.register')]);

    config(['services.google.client_id' => '']);
    $this->get(route('account'))->assertOk()->assertDontSee(__('register.sign_in.google'))->assertSee(__('account.send'));
    $this->get('/ar/account/with/google')->assertNotFound();
    $this->get('/auth/google/callback')->assertNotFound();
});

it('goes to Google with the registered address and asks only who they are', function () {
    $to = $this->get('/ar/account/with/google')->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($to, PHP_URL_QUERY), $asked);

    expect(parse_url($to, PHP_URL_HOST))->toBe('accounts.google.com')
        ->and($asked['redirect_uri'])->toBe(url('/auth/google/callback'))
        ->and(collect(explode(' ', $asked['scope']))->sort()->values()->all())->toBe(['email', 'openid', 'profile'])
        ->and($asked['state'])->not->toBeEmpty();
});

it('makes an account, then always asks for the phone before anything else', function () {
    backFromGoogle()->assertRedirect('/ar/account');
    $user = LinkedIdentity::query()->sole()->user;
    $this->assertAuthenticatedAs($user);
    expect($user)->name->toBe('علي التجريبي')->email->toBeNull()->phone_e164->toBeNull();

    foreach (['account', 'account.register'] as $page) {
        $this->get(route($page))->assertRedirect(route('account.phone'));
    }
    $this->get(route('account.phone'))->assertOk()->assertSee(__('register.phone.title'));

    Livewire::test(GivePhone::class)->set('phone', '12')->call('save')->assertHasErrors('phone')
        ->set('phone', '0770 111 0001')->call('save')->assertHasNoErrors()->assertRedirect(route('account'));
    expect($user->refresh())->given_phone_e164->toBe(GIVEN)->phone_e164->toBeNull()->phone_verified_at->toBeNull();

    // Known by now: the same person, and no question.
    auth()->logout();
    backFromGoogle();
    $this->assertAuthenticatedAs($user);
    $this->get(route('account'))->assertRedirect(route('account.register'));
    expect(User::query()->count())->toBe(1);
});

it('comes back to the language and the kind of account they chose', function () {
    Livewire::test(SignIn::class, ['register' => true])->call('signInWith', 'google')->assertHasErrors('kind')
        ->set('kind', 'driver')->call('signInWith', 'google')->assertHasErrors('kind')
        ->set('kind', 'factory')->call('signInWith', 'google')->assertRedirect(route('account.sso', ['provider' => 'google', 'as' => 'factory']));

    $this->withSession(['account.sso' => ['locale' => 'en', 'as' => 'factory']]);
    backFromGoogle()->assertRedirect('/en/account')->assertSessionHas('account.as', 'factory');
});

it('says so when Google was closed or answered wrongly', function () {
    Socialite::fake('google', fn () => throw new InvalidStateException);
    $this->get('/auth/google/callback?error=access_denied')->assertRedirect('/ar/account')->assertSessionHas('account.error');
    $this->get(route('account'))->assertSee(__('account.errors.sso'));
    $this->assertGuest();
});

it('never opens the account of our staff or a suspended one', function () {
    $staff = staff('owner');
    backFromGoogle(email: $staff->email)->assertRedirect('/ar/account');
    $user = LinkedIdentity::query()->sole()->user;
    expect($user->is($staff))->toBeFalse()->and($user->isStaff())->toBeFalse();

    auth()->logout();
    $user->forceFill(['suspended_at' => now()])->save();
    backFromGoogle()->assertSessionHas('account.error');
    $this->assertGuest();
});

it('asks for the code once when the number is known, and joins the two', function () {
    $company = Organization::factory()->create();
    $owner = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => GIVEN]);
    $owner->forceFill(['phone_verified_at' => now()])->save();
    $company->users()->attach($owner);

    backFromGoogle();
    $page = Livewire::test(GivePhone::class)->set('phone', GIVEN)->call('save')->assertNoRedirect()->assertSee(__('register.phone.known'));
    // Nothing is theirs before the code.
    $given = LinkedIdentity::query()->sole()->user;
    expect(Partners::of($given))->toBeEmpty()->and($given->given_phone_e164)->toBeNull();
    $page->set('code', '000000')->call('verify')->assertHasErrors('code');

    $page->set('code', sentCode())->call('verify')->assertRedirect(route('account'));
    $this->assertAuthenticatedAs($owner);
    expect(LinkedIdentity::query()->sole()->user_id)->toBe($owner->id);

    // From now on Google alone opens it.
    auth()->logout();
    backFromGoogle();
    $this->assertAuthenticatedAs($owner);
    $this->get(route('account'))->assertRedirectContains("/account/{$company->code}/");
});

it('keeps requests and companies away from somebody who only typed the number', function () {
    $stranger = User::factory()->create(['email' => null, 'password' => null, 'name' => 'غريب']);
    $stranger->identities()->create(['provider' => 'google', 'subject' => 'g-9']);
    $stranger->forceFill(['given_phone_e164' => GIVEN])->save();
    $theirs = Organization::factory()->create(['type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Pending, 'contact_phone_e164' => GIVEN, 'contact_unproven' => true]);
    $theirs->users()->attach($stranger);
    // The real owner of the number sends a request afterwards.
    $quote = QuoteRequest::factory()->create(['phone_e164' => GIVEN]);

    expect(MerchantAccount::claim($stranger))->toBeNull()
        ->and(OrderFromQuote::knownMerchant($quote))->toBeNull();

    $owner = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => GIVEN]);
    $owner->forceFill(['phone_verified_at' => now()])->save();
    expect(MerchantAccount::claim($owner)->is($theirs))->toBeFalse()
        ->and($quote->refresh()->organization_id)->not->toBe($theirs->id)
        ->and($owner->organizations()->whereKey($theirs->id)->exists())->toBeFalse();
});

it('moves what they registered to the account of the phone once they show it is theirs', function () {
    backFromGoogle();
    Livewire::test(GivePhone::class)->set('phone', GIVEN)->call('save');
    $given = LinkedIdentity::query()->sole()->user;
    $company = Organization::factory()->create(['status' => OrganizationStatus::Pending, 'contact_phone_e164' => GIVEN, 'contact_unproven' => true]);
    $company->users()->attach($given, ['role' => 'manager']);
    $quote = QuoteRequest::factory()->create(['phone_e164' => GIVEN]);

    $this->get(route('account.phone'))->assertOk()->assertSee(__('register.phone.confirm_title'));
    Livewire::test(GivePhone::class)->call('save')->set('code', sentCode())->call('verify')->assertRedirect(route('account'));

    $user = User::query()->where('phone_e164', GIVEN)->sole();
    expect($company->refresh()->contact_unproven)->toBeFalse()->and($company->users()->sole()->id)->toBe($user->id)
        ->and($user->name)->toBe('علي التجريبي')->and($given->refresh()->isClient())->toBeFalse();
    $this->get(route('account'));
    expect($quote->refresh()->organization_id)->toBe($company->id);
});

it('lets nobody try many numbers', function () {
    backFromGoogle();
    User::factory()->create(['phone_e164' => GIVEN]);
    $user = LinkedIdentity::query()->sole()->user;
    foreach (range(1, 10) as $_) {
        RateLimiter::hit("give-phone:{$user->id}", 3600);
    }
    Livewire::test(GivePhone::class)->set('phone', GIVEN)->call('save')->assertHasErrors('phone')->assertDontSee(__('register.phone.known'));
});
