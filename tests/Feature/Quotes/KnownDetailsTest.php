<?php

/* The request form of who is signed in: their own details are there already, and nobody else's (ADR 0025, 0031). */

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Livewire\QuoteForm;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Support\DialCodes;
use Livewire\Livewire;

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();
});

/** Somebody who came with Google and typed a number that nobody has proven. */
function withGoogle(string $phone = '+9647700000001', string $name = 'علي التجريبي'): User
{
    $user = User::factory()->create(['password' => null, 'phone_e164' => null, 'name' => $name]);
    $user->identities()->create(['provider' => 'google', 'subject' => 'g-'.$user->id]);
    $user->forceFill(['given_phone_e164' => $phone])->save();
    test()->actingAs($user);

    return $user;
}

it('fills in the number given after Google, the name and the company, and sends them', function () {
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Pending, 'name' => 'شركة الاختبار', 'country_iso3' => 'JOR']);
    $company->users()->attach(withGoogle());

    Livewire::test(QuoteForm::class, ['sheet' => true])
        ->assertSet('phone', '7700000001')->assertSet('phoneCountry', 'IRQ')->assertSet('name', 'علي التجريبي')
        ->assertSet('company', 'شركة الاختبار')->assertSet('country', 'JOR')->assertSee(__('quote.remember.account'))->assertSee(__('quote.remember.other'))
        ->set('quantity', '3000')->set('packing', 'drums_180kg')->set('consent', true)->call('submit')->assertHasNoErrors();

    expect(QuoteRequest::sole())->phone_e164->toBe('+9647700000001')->company->toBe('شركة الاختبار')->organization_id->toBeNull();
});

it('sends what they typed instead when they change it', function () {
    withGoogle();

    Livewire::test(QuoteForm::class)->assertSet('company', '')->assertSet('country', 'IRQ')
        ->set('phoneCountry', 'JOR')->set('phone', '0791234567')->set('company', 'شركة أخرى')
        ->set('quantity', '5')->set('packing', 'drums_180kg')->set('consent', true)->call('submit')->assertHasNoErrors();

    expect(QuoteRequest::sole()->phone_e164)->toBe('+962791234567')
        ->and(User::sole()->given_phone_e164)->toBe('+9647700000001');
});

it('never shows what others have under a number that was only typed', function () {
    $theirs = Organization::factory()->create(['name' => 'شركة الغير', 'contact_name' => 'صاحب الرقم', 'contact_phone_e164' => '+9647700000001']);
    $owner = User::factory()->create(['password' => null, 'name' => 'صاحب الرقم', 'phone_e164' => '+9647700000001']);
    $theirs->users()->attach($owner);
    QuoteRequest::factory()->create(['phone_e164' => '+9647700000001', 'company' => 'شركة الغير']);
    withGoogle(name: 'غريب');

    Livewire::test(QuoteForm::class)->assertSet('name', 'غريب')->assertSet('company', '')->assertDontSee('شركة الغير')->assertDontSee('صاحب الرقم');
});

it('knows who signed in with a phone by the contact of their company', function () {
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'contact_name' => 'سامي']);
    $user = asPartner($company);
    $user->update(['name' => $user->phone_e164]);
    Livewire::test(QuoteForm::class)->assertSet('name', '')->assertSet('phoneCountry', 'JOR');

    $company->update(['contact_phone_e164' => $user->phone_e164]);
    Livewire::test(QuoteForm::class)->assertSet('name', 'سامي');

    $company->update(['status' => OrganizationStatus::Suspended]);
    Livewire::test(QuoteForm::class)->assertSet('company', '');
});

it('stays empty for guests and for our staff, also when a client opened the page before them', function () {
    config(['responsecache.enabled' => true]);
    $user = withGoogle();
    $this->get('/ar/quote')->assertOk()->assertSee('7700000001');

    auth()->logout();
    $this->get('/ar/quote')->assertOk()->assertDontSee('7700000001')->assertDontSee($user->name);

    $this->actingAs(staff());
    Livewire::test(QuoteForm::class)->assertSet('phone', '')->assertSet('fromAccount', false)->assertSee(__('quote.remember.note'));
});

it('splits a number as the phone field keeps it', function (string $number, array $parts) {
    expect(DialCodes::split($number))->toBe($parts);
})->with([
    ['+9647700000001', ['IRQ', '7700000001']], ['+16135550123', ['CAN', '6135550123']], ['+447400123456', ['GBR', '7400123456']], ['+99912345', ['', '+99912345']],
]);
