<?php

use App\Enums\OrganizationType;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Organizations\Pages\ManageOrganizations;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Filament\Resources\Organizations\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Merchants\MerchantAccount;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\User;
use App\Partners\InvitePerson;
use App\Partners\Partners;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = staff('admin');
    $this->admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($this->admin);
    $this->company = Organization::factory()->create(['type' => OrganizationType::Manufacturer, 'name' => 'مصفى تجريبي']);
});

function people(Organization $company): mixed
{
    return Livewire::test(PeopleRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewOrganization::class]);
}

it('invites a person, who can sign in with their phone', function () {
    people($this->company)->callAction(TestAction::make('invite')->table(), ['name' => 'مسؤول التحميل', 'phone_e164' => '0770 000 0011'])
        ->assertHasNoFormErrors()->assertNotified(__('partners.people.invited', ['name' => 'مسؤول التحميل']))->assertSee('مسؤول التحميل');

    $person = $this->company->users()->sole();
    expect($person->only('phone_e164', 'name', 'email', 'password'))->toBe(['phone_e164' => '+9647700000011', 'name' => 'مسؤول التحميل', 'email' => null, 'password' => null])
        ->and($person->isPhoneUser())->toBeTrue()
        // They still have to confirm the phone before anything opens.
        ->and(Partners::of($person))->toHaveCount(0)
        ->and(Activity::query()->where('log_name', 'partners')->sole()->event)->toBe('invited');

    openPhoneLogin();
    $person->forceFill(['phone_verified_at' => now()])->save();
    expect(Partners::of($person->refresh())->sole()->is($this->company))->toBeTrue();

    // The invitation holds the address of the page and no code or password.
    people($this->company)->assertTableActionHasUrl('send', InvitePerson::message($this->company, $person), $person);
    expect(urldecode(InvitePerson::message($this->company, $person)))->toContain('9647700000011')->toContain('/ar/account')->toContain('مصفى تجريبي');

    // Twice changes nothing.
    people($this->company)->callAction(TestAction::make('invite')->table(), ['name' => 'اسم آخر', 'phone_e164' => '+9647700000011']);
    expect($this->company->users()->count())->toBe(1)->and($person->refresh()->name)->toBe('مسؤول التحميل')->and(Activity::query()->where('log_name', 'partners')->count())->toBe(1);
});

it('takes a person off the company', function () {
    $person = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+9647700000012']);
    $this->company->users()->attach($person);
    people($this->company)->callAction(TestAction::make('remove')->table($person))->assertNotified();
    expect($this->company->users()->count())->toBe(0)->and(User::query()->whereKey($person->id)->exists())->toBeTrue();
});

it('keeps a merchant\'s contact out once they are taken off', function () {
    $phone = '+9647700000014';
    $merchant = Organization::factory()->create(['contact_phone_e164' => $phone]);
    $person = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => $phone]);
    $person->forceFill(['phone_verified_at' => now()])->save();
    // Their phone is the company's contact, so the account opened by itself.
    expect(MerchantAccount::claim($person)?->is($merchant))->toBeTrue();

    people($merchant)->callAction(TestAction::make('remove')->table($person))->assertNotified();
    expect(MerchantAccount::claim($person->refresh()))->toBeNull()->and(Partners::of($person))->toHaveCount(0)
        ->and(MerchantAccount::isExpected($phone))->toBeFalse()->and($merchant->refresh()->contact_phone_e164)->toBeNull()
        ->and(Activity::query()->where('log_name', 'partners')->sole()->properties['contact_phone_e164'])->toBe($phone);
});

it('takes a phone in Arabic digits, or as WhatsApp copies it', function (string $typed) {
    people($this->company)->callAction(TestAction::make('invite')->table(), ['name' => 'مسؤول التحميل', 'phone_e164' => $typed])->assertHasNoFormErrors();
    expect($this->company->users()->sole()->phone_e164)->toBe('+9647700000015');
})->with(['٠٧٧٠ ٠٠٠ ٠٠١٥', "\u{202A}+964 770 000 0015\u{202C}"]);

it('never gives a company to our staff, whatever phone they have', function () {
    $colleague = staff('editor');
    $colleague->update(['phone_e164' => '+9647700000013']);
    people($this->company)->callAction(TestAction::make('invite')->table(), ['name' => 'زميل', 'phone_e164' => '+9647700000013'])
        ->assertNotified(__('partners.people.not_possible'));
    expect($this->company->users()->count())->toBe(0);
});

it('lets only those who may change companies invite', function () {
    $viewer = staff('sales');
    $viewer->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($viewer);
    $person = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+9647700000014']);
    $this->company->users()->attach($person);
    people($this->company)->assertActionHidden(TestAction::make('invite')->table())->assertActionHidden(TestAction::make('remove')->table($person));
});

it('shows the company with its people', function () {
    $this->company->users()->attach(User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+9647700000015', 'name' => 'شخص تجريبي']));
    $this->get(OrganizationResource::getUrl('view', ['record' => $this->company]))->assertOk()->assertSee('مصفى تجريبي')->assertSee('شخص تجريبي')->assertSee(__('partners.people.title'));
    Livewire::test(ManageOrganizations::class)->assertCanSeeTableRecords([$this->company])->assertTableColumnStateSet('users_count', 1, $this->company);
});

it('says when a truck should arrive', function () {
    $trip = Shipment::factory()->driven(ShipmentStatus::InTransit)->create();
    $page = fn () => Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no]);
    $page()->callAction('expected', ['day' => now()->subDay()->toDateString()])->assertHasFormErrors(['day']);
    $page()->callAction('expected', ['day' => now()->addDays(3)->toDateString()])->assertHasNoFormErrors();
    expect($trip->refresh()->expected_on->toDateString())->toBe(now()->addDays(3)->toDateString())
        ->and($trip->events()->where('type', ShipmentEventType::Expected)->sole()->user_id)->toBe($this->admin->id);
    $page()->assertSee(now()->addDays(3)->format('Y-m-d'));

    $page()->callAction('expected', ['day' => null]);
    expect($trip->refresh()->expected_on)->toBeNull();
    $trip->update(['status' => ShipmentStatus::Arrived]);
    $page()->assertActionHidden('expected');
});
