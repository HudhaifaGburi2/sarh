<?php

use App\Enums\Refusal;
use App\Loads\AcceptLoad;
use App\Models\Load;
use App\Models\User;
use App\Support\Origin;
use Filament\Facades\Filament;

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
