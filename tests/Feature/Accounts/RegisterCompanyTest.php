<?php

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Events\CompanyApproved;
use App\Events\CompanyRegistered;
use App\Livewire\Account\Register;
use App\Livewire\Account\SignIn;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use App\Partners\ApproveCompany;
use App\Partners\Partners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
});

/** Signed in, and no company yet. */
function newcomer(string $phone = '+9647701110002'): User
{
    $user = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => $phone, 'name' => $phone]);
    $user->forceFill(['phone_verified_at' => now()])->save();
    test()->actingAs($user);

    return $user;
}

/** The factory's form, filled in as short as it goes. */
function factoryForm(Product $product)
{
    return Livewire::test(Register::class, ['as' => 'factory'])->assertOk()
        ->set('name', 'مصنع تجريبي')->set('person', 'أحمد التجريبي')->set('supplies', [(string) $product->category_id])->set('governorate', 'nineveh')->set('consent', true);
}

it('says who the page is for, with a way to register each of them', function () {
    $page = $this->get(route('account'))->assertOk()->assertSee(__('site.nav.client_login'))->assertSee(__('register.who.title'))->assertSee(route('driver.app'));

    foreach (['merchant', 'factory', 'carrier', 'broker'] as $kind) {
        $page->assertSee(__("register.kinds.{$kind}.name"))->assertSee(route('account.register', ['as' => $kind]));
    }
    // The type is only asked for on the way to registering.
    $page->assertDontSee(__('register.kind_choose'));
    $this->get(route('account.register', ['as' => 'factory']))->assertOk()->assertSee(__('register.kind'));
    config(['sarh.features.client_portal' => false]);
    $this->get(route('account.register'))->assertNotFound();
});

it('asks for the type before the code, and opens its form after it', function () {
    Livewire::test(SignIn::class, ['register' => true])->set('phone', '07701110002')->call('sendCode')->assertHasErrors('kind')
        ->set('kind', 'driver')->assertSee(__('register.who.driver_open'))->call('sendCode')->assertHasErrors('kind')
        ->set('kind', 'factory')->call('sendCode')->assertHasNoErrors()->set('code', sentCode())->call('verify')->assertRedirect(route('account'));
    $this->get(route('account'))->assertRedirect(route('account.register', ['as' => 'factory']));
    $this->get(route('account.register', ['as' => 'factory']))->assertOk()->assertSee(__('register.fields.supplies'));
});

it('lets only this page and the driver app ask where the phone is', function () {
    expect($this->get(route('account.register'))->headers->get('Permissions-Policy'))->toContain('geolocation=(self)')
        ->and($this->get(route('account'))->headers->get('Permissions-Policy'))->toContain('geolocation=()');
});

it('registers a factory with its products and place, waiting for approval', function () {
    Event::fake([CompanyRegistered::class]);
    $user = newcomer();
    $product = Product::factory()->create(['is_published' => true]);

    factoryForm($product)->call('locate', 36.34, 43.13)->set('trucksPerDay', '٢٠')->set('hours', 'من 8 إلى 4')->call('submit')->assertHasNoErrors()
        ->assertSee(__('register.waiting.title'))->assertSee('مصنع تجريبي');

    $factory = Organization::query()->sole();
    $site = $factory->sites()->sole();
    expect($factory)->type->toBe(OrganizationType::Manufacturer)->status->toBe(OrganizationStatus::Pending)->contact_phone_e164->toBe($user->phone_e164)->contact_unproven->toBeFalse()
        ->and($site)->city->toBe('نينوى')->trucks_per_day->toBe(20)->and((float) $site->latitude)->toBe(36.34)
        ->and($site->products()->pluck('products.id')->all())->toContain($product->id)
        ->and($user->refresh()->name)->toBe('أحمد التجريبي');
    Event::assertDispatchedTimes(CompanyRegistered::class, 1);

    // It opens nothing, and no order can name it, until staff approve it.
    expect(Partners::of($user))->toBeEmpty()->and(Site::query()->usable()->count())->toBe(0);
    $this->get(route('account.page', [$factory, 'groups']))->assertNotFound();
    $this->get(route('account'))->assertRedirect(route('account.register', ['as' => 'factory']));

    app(ApproveCompany::class)($factory, staff());
    expect(Partners::of($user->refresh()))->toHaveCount(1)->and(Site::query()->usable()->supplying($product->id)->sole()->id)->toBe($site->id);
    $this->actingAs($user)->get(route('account'))->assertRedirect(route('account.page', [$factory, 'groups']));
});

it('corrects the same factory while it waits, and not after', function () {
    $user = newcomer();
    $product = Product::factory()->create(['is_published' => true]);
    factoryForm($product)->call('submit')->call('edit')->assertSet('name', 'مصنع تجريبي')->assertSet('governorate', 'nineveh')
        ->set('name', 'مصنع الشمال التجريبي')->set('supplies', [])->set('other', 'نفط أسود')->call('submit')->assertHasNoErrors();
    expect($factory = Organization::query()->sole())->name->toBe('مصنع الشمال التجريبي')->and(Site::query()->sole())->other_products->toBe('نفط أسود');

    Event::fake([CompanyApproved::class]);
    app(ApproveCompany::class)($factory, staff());
    app(ApproveCompany::class)($factory->refresh(), staff());
    Event::assertDispatchedTimes(CompanyApproved::class, 1);
    $this->actingAs($user);
    factoryForm($product)->set('name', 'اسم آخر')->call('submit');
    expect(Organization::query()->sole()->name)->toBe('مصنع الشمال التجريبي');
});

it('shows every mistake at once and refuses what cannot be', function () {
    newcomer();
    Livewire::test(Register::class, ['as' => 'factory'])->call('submit')->assertHasErrors(['name', 'person', 'supplies', 'governorate', 'consent']);
    $page = factoryForm(Product::factory()->create(['is_published' => true]));
    // Amman is not in Iraq.
    $page->call('locate', 31.95, 35.93)->assertHasErrors('latitude')->assertSet('latitude', null);
    $page->set('trucksPerDay', 'كثير')->set('supplies', ['999999'])->call('submit')->assertHasErrors(['trucksPerDay', 'supplies'])->assertSee(__('register.errors.trucks'))->assertSee(__('register.errors.supplies'));
    expect(Organization::query()->count())->toBe(0);
});

it('reads a map link, a short one too, and asks nobody but Google', function () {
    newcomer();
    Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/X/@33.1,44.1,15z/data=!3d33.3152!4d44.3661'])]);
    $page = Livewire::test(Register::class, ['as' => 'factory']);

    $page->set('mapLink', 'https://maps.app.goo.gl/AbCdEf12345')->assertHasNoErrors()->assertSet('latitude', 33.3152)->assertSet('longitude', 44.3661);
    $page->call('forgetPlace')->set('mapLink', '٣٦.٣٤, ٤٣.١٣')->assertSet('latitude', 36.34);
    $page->call('forgetPlace')->set('mapLink', 'https://evil.example/33.3')->assertHasErrors('mapLink');
    Http::assertSentCount(1);
});

it('registers the other kinds with their own few questions', function (string $kind, OrganizationType $type, array $extra, bool $opens) {
    $user = newcomer();
    Livewire::test(Register::class, ['as' => $kind])->set('name', 'شركة تجريبية')->set('person', 'أحمد التجريبي')->assertSet('country', 'IRQ')->set('consent', true)->fill($extra)->call('submit')->assertHasNoErrors();
    expect(Organization::query()->sole())->type->toBe($type)->status->toBe(OrganizationStatus::Pending)->and(Partners::of($user)->isNotEmpty())->toBe($opens);
})->with([
    'merchant' => ['merchant', OrganizationType::Merchant, [], true],
    'carrier' => ['carrier', OrganizationType::Carrier, ['fleetSize' => '12'], false],
    'broker' => ['broker', OrganizationType::Broker, ['licenceNo' => 'T-1'], false],
]);

it('is closed to guests, to staff and to unconfirmed phones', function () {
    Livewire::test(Register::class)->assertStatus(419);
    $this->actingAs(staff());
    Livewire::test(Register::class)->assertStatus(419);
    $user = newcomer();
    $user->forceFill(['phone_verified_at' => null])->save();
    Livewire::test(Register::class, ['as' => 'merchant'])->set('name', 'س')->set('person', 'ص')->set('consent', true)->set('country', 'IRQ')->call('submit')->assertHasErrors('name');
});
