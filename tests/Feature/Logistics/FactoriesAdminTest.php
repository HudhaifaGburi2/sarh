<?php

/* What staff do with companies that registered themselves (ADR 0031): approve them, and find the factory of a product. */

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\Source;
use App\Filament\Pages\TruckMap;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Organizations\Pages\ManageOrganizations;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Filament\Resources\Sites\Pages\ManageSites;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use App\Partners\RegisterCompany;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->staff = staff('owner');
    $this->product = Product::factory()->create(['is_published' => true]);
});

/** A factory as it registers, with everything filled in. */
function registeredFactory(Product $product, string $name = 'مصنع تجريبي', string $phone = '+9647701110003'): Organization
{
    $user = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => $phone]);
    $user->forceFill(['phone_verified_at' => now()])->save();

    return app(RegisterCompany::class)($user, OrganizationType::Manufacturer, [
        'name' => $name, 'person' => 'أحمد التجريبي', 'supplies' => [$product->category_id], 'other' => 'زيوت', 'governorate' => 'nineveh', 'latitude' => 36.34, 'longitude' => 43.13,
        'trucks_per_day' => 20, 'bodies' => ['tank'], 'hours' => 'من 8 إلى 4',
    ], Source::Company);
}

it('tells staff in the bell, shows what the factory loads, and approves it', function () {
    $factory = registeredFactory($this->product);
    expect($this->staff->notifications()->count())->toBe(1)->and($this->staff->notifications()->sole()->data['title'])->toContain('مصنع تجريبي');
    $this->actingAs($this->staff);
    expect(OrganizationResource::getNavigationBadge())->toBe('1');

    Livewire::test(ViewOrganization::class, ['record' => $factory->id])->assertOk()->assertSee('زيوت')->assertSee('من 8 إلى 4')->assertSee(__('logistics.governorates.nineveh'))
        ->callAction('approve')->assertNotified(__('register.admin.approved', ['name' => $factory->name]))->assertActionHidden('approve');
    expect($factory->refresh()->status)->toBe(OrganizationStatus::Approved)->and(OrganizationResource::getNavigationBadge())->toBeNull();
});

it('warns when the same factory is there already, or its number is not proven', function () {
    Organization::factory()->create(['type' => OrganizationType::Manufacturer, 'name' => 'مصنع تجريبي', 'status' => OrganizationStatus::Approved]);
    $factory = registeredFactory($this->product);
    $factory->update(['contact_unproven' => true]);
    $this->actingAs($this->staff);
    Livewire::test(ViewOrganization::class, ['record' => $factory->id])->assertSee(__('register.admin.unproven'))
        ->mountAction('approve')->assertMountedActionModalSee(__('register.admin.unproven'))->assertMountedActionModalSee('انتبه');
});

it('offers an order only approved factories, those that supply the product first', function () {
    $factory = registeredFactory($this->product);
    $site = $factory->sites()->sole();
    $other = Site::factory()->create(['type' => 'manufacturer', 'name' => 'مصنع آخر']);
    $this->actingAs($this->staff);
    $options = function (): array {
        $found = [];
        Livewire::test(CreateOrder::class)->fillForm(['product_id' => $this->product->id])
            ->assertFormFieldExists('loading_site_id', function (Select $field) use (&$found): bool {
                $found = $field->getOptions();

                return true;
            });

        return $found;
    };

    expect(array_keys($options()))->toBe([$other->id]);
    $factory->update(['status' => OrganizationStatus::Approved]);
    expect($options())->toHaveKeys([__('register.admin.these'), __('register.admin.rest')])
        ->and(array_keys($options()[__('register.admin.these')]))->toBe([$site->id])->and(array_keys($options()[__('register.admin.rest')]))->toBe([$other->id]);
    // What to know before trucks are sent.
    Livewire::test(CreateOrder::class)->fillForm(['product_id' => $this->product->id, 'loading_site_id' => $site->id])->assertSee('من 8 إلى 4')->assertSee(__('register.admin.per_day', ['count' => 20]));
});

it('filters companies, places and orders by product and factory', function () {
    $factory = registeredFactory($this->product);
    $another = Product::factory()->create(['is_published' => true]);
    $second = registeredFactory($another, 'مصنع ثانٍ', '+9647701110004');
    $this->actingAs($this->staff);

    Livewire::test(ManageOrganizations::class)->filterTable('supplies', $this->product->id)->assertCanSeeTableRecords([$factory])->assertCanNotSeeTableRecords([$second]);
    Livewire::test(ManageSites::class)->filterTable('product', $another->id)->assertCanSeeTableRecords($second->sites)->assertCanNotSeeTableRecords($factory->sites);
    [$mine, $theirs] = [Order::factory()->create(['product_id' => $this->product->id, 'loading_site_id' => $factory->sites()->sole()->id]), Order::factory()->create(['product_id' => $another->id])];
    Livewire::test(ListOrders::class)->filterTable('loading_site_id', $factory->sites()->sole()->id)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
});

it('keeps what a factory said when staff save its place', function () {
    $site = registeredFactory($this->product)->sites()->sole();
    $this->actingAs($this->staff);
    Livewire::test(ManageSites::class)->callTableAction('edit', $site, ['trucks_per_day' => 25])->assertHasNoTableActionErrors();
    expect($site->refresh())->trucks_per_day->toBe(25)->truck_bodies->toBe(['tank'])->loading_hours->toBe('من 8 إلى 4');
});

it('shows approved factories on the truck map', function () {
    $factory = registeredFactory($this->product);
    $this->actingAs($this->staff);
    expect((new TruckMap)->factories())->toBeEmpty();
    $factory->update(['status' => OrganizationStatus::Approved]);
    expect((new TruckMap)->factories())->toHaveCount(1)->first()->at->toBe([36.34, 43.13]);
    Livewire::test(TruckMap::class)->assertSeeHtml('data-factories')->assertSee('مصنع تجريبي');
});
