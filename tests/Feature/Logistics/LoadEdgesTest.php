<?php

use App\Enums\LoadStatus;
use App\Enums\Refusal;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Loads\AcceptLoad;
use App\Loads\RunLoad;
use App\Models\Load;
use App\Models\Organization;
use App\Models\User;
use App\Support\Origin;
use App\Support\Weight;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** Loads and orders at their edges: what staff change after the announcement, and late in its life. */
beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo('2027-03-10 09:00:00');
});

function loadsOffice(): User
{
    $user = staff('admin');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    return $user;
}

it('asks for papers that last until the end of loading', function () {
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-11', 'loading_to' => '2027-03-20']);
    $ends = driverFor($load, ['licence_expires_on' => '2027-03-19']);
    $lasts = driverFor($load, ['licence_expires_on' => '2027-03-20']);

    expect(refusal(fn () => app(AcceptLoad::class)($load, $ends, asDriver($ends))))->toBe(Refusal::ExpiredDocument)
        ->and(refusal(fn () => app(AcceptLoad::class)($load, $ends, Origin::staff(User::factory()->create()))))->toBe(Refusal::ExpiredDocument)
        ->and(refusal(fn () => app(AcceptLoad::class)($load, $lasts, asDriver($lasts))))->toBeNull();
});

it('does not open a load again to end before its loading begins', function () {
    loadsOffice();
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-13', 'loading_to' => '2027-03-15']);
    app(RunLoad::class)->close($load);

    Livewire::test(ViewLoad::class, ['record' => $load->id])
        ->callAction('reopen', ['loading_to' => '2027-03-12'])->assertHasFormErrors(['loading_to' => __('loads.errors.window')])
        ->setActionData(['loading_to' => '2027-03-13'])->callMountedAction()->assertHasNoFormErrors();
    expect($load->refresh()->status)->toBe(LoadStatus::Open);
});

it('makes a scheduled load a draft again when its time is taken away', function () {
    loadsOffice();
    $load = Load::factory()->create(['publish_at' => now()->addDay()]);
    app(RunLoad::class)->publish($load);

    // Another time is still a time.
    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['publish_at' => '2027-03-11 15:00'])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->status)->toBe(LoadStatus::Scheduled);

    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['publish_at' => null])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->status)->toBe(LoadStatus::Draft);
    Livewire::test(ViewLoad::class, ['record' => $load->id])->callAction('publish');
    expect($load->refresh()->status)->toBe(LoadStatus::Open);
});

it('does not take the driver of a deleted company for an independent one', function () {
    $load = Load::factory()->open()->create();
    $company = Organization::factory()->carrier()->create();
    $driver = driverFor($load, ['organization_id' => $company->id]);
    $company->delete();

    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver->refresh(), asDriver($driver))))->toBe(Refusal::NotApproved);
    $company->restore();
    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver->refresh(), asDriver($driver))))->toBeNull();
});

it('does not read a comma before a decimal as thousands', function (string $typed, ?int $kg) {
    expect(Weight::kg($typed))->toBe($kg);
})->with([
    ['1,000', 1000000], ['١٬٠٠٠', 1000000], ['12,500.5', 12500500], ['1,250,000', 1250000000], ['34.5', 34500], ['٣٤٫٥', 34500], [' 1 000 ', 1000000],
    ['34,5', null], ['٣٤،٥', null], ['12,50', null], ['1,00,000', null], [',5', null], ['كثير', null], ['', null],
]);
