<?php

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\QuoteStatus;
use App\Livewire\Account\Requests;
use App\Livewire\Account\SignIn;
use App\Merchants\MerchantAccount;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => openPhoneLogin());

it('opens an account from the phone of a request, once the code is confirmed', function () {
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
    $mine = QuoteRequest::factory()->create(['phone_e164' => '+962790000001', 'company' => 'شركة تجريبية']);
    $spam = QuoteRequest::factory()->status(QuoteStatus::Spam)->create(['phone_e164' => '+962790000001']);
    $other = QuoteRequest::factory()->create();
    expect(Organization::count())->toBe(0);

    $page = Livewire::test(SignIn::class)
        ->set('phone', '+962 79 000 0001')->call('sendCode')->assertHasNoErrors()
        ->set('code', '1')->call('verify')->assertHasErrors('code');
    expect(Organization::count())->toBe(0);
    $page->set('code', sentCode())->call('verify')->assertRedirect(route('account'));

    // Nothing is agreed yet, so the requests open first.
    $home = $this->get(route('account'));
    $company = Organization::sole();
    $home->assertRedirect(route('account.page', [$company, 'requests']));
    Livewire::test(Requests::class, ['company' => $company])->assertSee($mine->reference)->assertDontSee($other->reference)->assertDontSee($spam->reference);

    expect($company->name)->toBe('شركة تجريبية')
        ->and($company->type)->toBe(OrganizationType::Merchant)
        ->and($company->status)->toBe(OrganizationStatus::Pending)
        ->and($mine->refresh()->organization_id)->toBe($company->id)
        ->and($other->refresh()->organization_id)->toBeNull();
});

it('adds later requests to the same company', function () {
    $user = User::factory()->create(['phone_e164' => '+962790000002'])->forceFill(['phone_verified_at' => now()]);
    $user->save();
    QuoteRequest::factory()->create(['phone_e164' => $user->phone_e164]);
    $company = MerchantAccount::claim($user);
    QuoteRequest::factory()->create(['phone_e164' => $user->phone_e164]);

    expect(MerchantAccount::claim($user)->is($company))->toBeTrue()->and(MerchantAccount::requests($company))->toHaveCount(2);
});

it('claims nothing for an unconfirmed phone', function () {
    $user = User::factory()->create(['phone_e164' => '+962790000003']);
    QuoteRequest::factory()->create(['phone_e164' => $user->phone_e164]);
    expect(MerchantAccount::claim($user))->toBeNull()->and(Organization::count())->toBe(0);
});

it('shows the page in both languages, out of search engines', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    openPhoneLogin();
    $this->get("/{$locale}/account")->assertOk()->assertSee(__('account.send', [], $locale))->assertSee('noindex', false);
})->with(['ar', 'en']);
