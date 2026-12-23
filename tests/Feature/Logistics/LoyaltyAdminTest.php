<?php

use App\Enums\DriverStatus;
use App\Enums\PlaceStatus;
use App\Enums\RewardStatus;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Filament\Pages\ManageLoyaltySettings;
use App\Filament\Resources\Drivers\Pages\ViewDriver;
use App\Filament\Resources\Drivers\RelationManagers\PointsRelationManager;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\LoyaltyRequests\LoyaltyRequestResource;
use App\Filament\Resources\LoyaltyRequests\Pages\ListLoyaltyRequests;
use App\Filament\Resources\LoyaltyRequests\Widgets\LoyaltyStats;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Filament\Resources\LoyaltyRewards\Pages\ManageLoyaltyRewards;
use App\Loyalty\ChooseReward;
use App\Loyalty\CorrectPoints;
use App\Loyalty\Points;
use App\Loyalty\SettleReward;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltyReward;
use App\Models\Shipment;
use App\Models\User;
use App\Settings\LoyaltySettings;
use App\Support\Origin;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** A driver with points left, who chose a reward. */
function chosenReward(string $name = 'سائق المكافأة'): LoyaltyRequest
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name])->load('user');
    app(CorrectPoints::class)($driver, 150, 'هدية البداية', User::factory()->create());

    return app(ChooseReward::class)($driver, LoyaltyReward::factory()->create(), asDriver($driver));
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo('2027-03-10 09:00:00');
    $this->office = staff('admin');
    $this->office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($this->office);
    loyaltyProgram();
});

it('opens for admins, read-only for sales, and not for editors or drivers', function () {
    $request = chosenReward();
    $lists = [LoyaltyRequestResource::getUrl(), LoyaltyRewardResource::getUrl()];
    foreach ([...$lists, ManageLoyaltySettings::getUrl()] as $url) {
        $this->get($url)->assertOk();
    }
    expect(LoyaltyRequestResource::getNavigationBadge())->toBe('1');

    $this->actingAs(staff('sales'));
    foreach ($lists as $url) {
        $this->get($url)->assertOk();
    }
    $this->get(ManageLoyaltySettings::getUrl())->assertForbidden();
    Livewire::test(ListLoyaltyRequests::class)->assertActionHidden(TestAction::make('approve')->table($request));
    Livewire::test(ManageLoyaltyRewards::class)->assertActionHidden('create');
    Livewire::test(PointsRelationManager::class, ['ownerRecord' => $request->driver, 'pageClass' => ViewDriver::class])->assertActionHidden(TestAction::make('correct')->table());

    foreach ([staff('editor'), $request->driver->user] as $user) {
        $this->actingAs($user);
        foreach ([...$lists, ManageLoyaltySettings::getUrl()] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
});

it('approves, hands over and refuses rewards', function () {
    $request = chosenReward();
    $list = Livewire::test(ListLoyaltyRequests::class)->assertCanSeeTableRecords([$request])
        ->assertActionHidden(TestAction::make('give')->table($request))
        ->callAction(TestAction::make('approve')->table($request), ['note' => 'جاهزة يوم الخميس'])->assertHasNoFormErrors()->assertNotified(__('loyalty.actions.approved'))->assertDispatched('reward-settled');
    expect($request->refresh()->status)->toBe(RewardStatus::Approved)->and($request->handled_by)->toBe($this->office->id);

    $list->set('activeTab', 'to_give')->assertCanSeeTableRecords([$request])
        ->callAction(TestAction::make('give')->table($request))->assertHasNoFormErrors();
    expect($request->refresh()->status)->toBe(RewardStatus::Given)->and($request->note)->toBe('جاهزة يوم الخميس');

    $other = chosenReward('سائق آخر');
    Livewire::test(ListLoyaltyRequests::class)
        ->callAction(TestAction::make('refuse')->table($other), ['note' => ''])->assertHasFormErrors(['note'])
        ->fillForm(['note' => 'نفدت البطاقات'])->callMountedAction()->assertHasNoFormErrors()
        ->set('activeTab', 'done')->assertCanSeeTableRecords([$request, $other])->assertSee('نفدت البطاقات');
    expect($other->refresh()->status)->toBe(RewardStatus::Refused)->and(Points::of($other->driver))->toBe(150);
});

it('changes nothing when the driver called it off meanwhile, and says so', function () {
    $request = chosenReward();
    $list = Livewire::test(ListLoyaltyRequests::class)->mountAction(TestAction::make('approve')->table($request));
    app(SettleReward::class)->cancel($request, asDriver($request->driver));
    $list->callMountedAction()->assertNotified(__('refusals.reward_settled', ['status' => RewardStatus::Cancelled->getLabel()]));
    expect($request->refresh()->status)->toBe(RewardStatus::Cancelled)->and($request->handled_by)->toBeNull();
});

it('adds up what the program costs', function () {
    $given = chosenReward();
    $given->update(['status' => RewardStatus::Given, 'given_at' => now()]);
    chosenReward();
    chosenReward()->update(['status' => RewardStatus::Given, 'given_at' => now()->subYear()]);
    Shipment::factory()->count(4)->driven(ShipmentStatus::Closed, $given->driver)->create(['closed_at' => now()]);

    // 3 × 50 points left, at 0.25; 25 USD given this year over 4 trips.
    $stats = Livewire::test(LoyaltyStats::class)->assertSee('150')->assertSee('37.50 USD')->assertSee('25 USD')->assertSee('6.25 USD');

    // The numbers follow what is done in the list below them.
    app(SettleReward::class)->give(LoyaltyRequest::query()->where('status', RewardStatus::Requested)->sole(), Origin::staff($this->office));
    $stats->dispatch('reward-settled')->assertSee('50 USD')->assertSee('12.50 USD');
});

it('keeps the list of rewards', function () {
    $page = Livewire::test(ManageLoyaltyRewards::class)
        ->callAction('create', ['name_ar' => '', 'kind' => 'fuel', 'points' => 0, 'cost_usd' => -1])->assertHasFormErrors(['name_ar', 'points', 'cost_usd'])
        ->fillForm(['name_ar' => 'إطار جديد', 'name_en' => 'New tyre', 'kind' => 'truck', 'points' => 800, 'cost_usd' => 200, 'stock' => null, 'is_active' => true])->callMountedAction()->assertHasNoFormErrors();
    $reward = LoyaltyReward::sole();
    expect($reward->only('points', 'cost_usd', 'stock'))->toBe(['points' => 800, 'cost_usd' => '200.00', 'stock' => null]);

    app()->setLocale('ar');
    Livewire::test(ManageLoyaltyRewards::class)->assertSee('800')->assertDontSee('٨٠٠');
    $page->assertCanSeeTableRecords([$reward])->assertSee('200 USD')
        ->callAction(TestAction::make('edit')->table($reward), ['is_active' => false, 'stock' => 3])->assertHasNoFormErrors()
        ->callAction(TestAction::make('delete')->table($reward));
    expect($reward->refresh()->trashed())->toBeTrue()->and($reward->is_active)->toBeFalse();
});

it('does not bring back what drivers chose while the office had the reward open', function () {
    $reward = LoyaltyReward::factory()->create(['stock' => 5]);
    $edit = TestAction::make('edit')->table($reward);
    $page = Livewire::test(ManageLoyaltyRewards::class)->mountAction($edit);
    $reward->decrement('stock', 2);
    $page->fillForm(['cost_usd' => 27])->callMountedAction()->assertHasNoFormErrors();
    expect($reward->refresh()->only('stock', 'cost_usd'))->toBe(['stock' => 3, 'cost_usd' => '27.00']);

    // A number they typed is theirs.
    $page->callAction($edit, ['stock' => 10])->assertHasNoFormErrors();
    expect($reward->refresh()->stock)->toBe(10);
    $page->callAction($edit, ['stock' => null])->assertHasNoFormErrors();
    expect($reward->refresh()->stock)->toBeNull();
});

it('sets the program: opens it, changes points and levels, and adds Eid', function () {
    loyaltyProgram(false);
    Livewire::test(ListLoyaltyRequests::class)->assertSee(__('loyalty.hints.closed'));

    $level = fn (array $change): array => ['name_ar' => 'مستوى', 'name_en' => 'Level', 'trips' => 0, 'early_minutes' => 0, 'gain_ar' => null, 'gain_en' => null, ...$change];
    $page = Livewire::test(ManageLoyaltySettings::class)->assertSchemaStateSet(['is_open' => false, 'point_usd' => '0.25'])
        ->fillForm(['levels' => [$level(['trips' => 5])]])->call('save')->assertHasFormErrors(['levels'])
        ->fillForm(['levels' => [$level([]), $level(['trips' => 0])]])->call('save')->assertHasFormErrors()
        ->fillForm(['levels' => [$level([]), $level(['name_ar' => 'ثانٍ', 'trips' => '12', 'early_minutes' => '15'])], 'holidays' => [['name' => 'عيد الأضحى', 'from' => '2027-05-16', 'to' => '2027-05-10']]])->call('save')->assertHasFormErrors()->assertSee(__('loyalty.settings.holiday_order'));
    expect(app(LoyaltySettings::class)->refresh()->is_open)->toBeFalse();

    $page->fillForm(['late_days' => '0'])->call('save')->assertHasFormErrors(['late_days']);
    $page->fillForm(['is_open' => true, 'point_usd' => '0.3', 'late_limit' => '2', 'late_days' => '60', 'points' => ['trip_home' => '12'], 'holidays' => [['name' => 'عيد الأضحى', 'from' => '2027-05-16', 'to' => '2027-05-19']]])
        ->call('save')->assertHasNoFormErrors()->assertNotified(__('loyalty.settings.saved'));
    $saved = app(LoyaltySettings::class)->refresh();
    expect($saved->is_open)->toBeTrue()->and($saved->point_usd)->toBe('0.3')->and([$saved->late_limit, $saved->late_days])->toBe([2, 60])->and($saved->points['trip_home'])->toBe(12)->and($saved->points['trip_abroad'])->toBe(20)
        ->and($saved->levels[1])->toBe($level(['name_ar' => 'ثانٍ', 'trips' => 12, 'early_minutes' => 15]))
        ->and($saved->holidays)->toBe([['name' => 'عيد الأضحى', 'from' => '2027-05-16', 'to' => '2027-05-19']]);
});

it('shows a driver\'s points on their page, and corrects them', function () {
    $request = chosenReward();
    $driver = $request->driver;
    $driver->forceFill(['invited_by_id' => Driver::factory()->create(['full_name' => 'صاحب الدعوة'])->id])->save();
    pastTrips($driver, 7);
    loyaltyProgram(change: ['late_limit' => 1]);
    Load::factory()->create()->places()->create(['driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'status' => PlaceStatus::NoShow, 'source' => Source::Admin, 'is_late' => true, 'ended_at' => now()]);

    $page = Livewire::test(PointsRelationManager::class, ['ownerRecord' => $driver, 'pageClass' => ViewDriver::class])
        ->assertSee(__('loyalty.fields.held').' '.now()->addDays(90)->setTimezone((string) config('sarh.display_timezone'))->format('Y-m-d'))
        ->assertSee(__('loyalty.fields.balance').': 50')->assertSee('فضي')->assertSee('صاحب الدعوة')->assertSee('+150')->assertSee('-100')->assertSee('هدية البداية')
        ->callAction(TestAction::make('correct')->table(), ['points' => 0, 'note' => ''])->assertHasFormErrors(['points', 'note'])
        ->fillForm(['points' => -20, 'note' => 'نقلة حُسبت مرتين'])->callMountedAction()->assertHasNoFormErrors();
    expect(Points::of($driver))->toBe(30)->and($driver->loyaltyEntries()->latest('id')->first()->only('note', 'created_by'))->toBe(['note' => 'نقلة حُسبت مرتين', 'created_by' => $this->office->id]);

    $page->callAction(TestAction::make('correct')->table(), ['points' => -31, 'note' => 'كثير']);
    expect(Points::of($driver))->toBe(30);
});

it('offers early access on a load while the program is open', function () {
    $load = Load::factory()->create(['early_access' => true]);
    Livewire::test(CreateLoad::class)->assertFormFieldVisible('early_access')->assertSchemaStateSet(['early_access' => true])
        ->fillForm(['audience' => 'chosen'])->assertFormFieldHidden('early_access');
    Livewire::test(ViewLoad::class, ['record' => $load->id])->assertDontSee(__('loads.fields.public_at'))->callAction('publish')->assertSee(__('loads.fields.public_at'))->assertSee('2027-03-10 12:30');
    Livewire::test(EditLoad::class, ['record' => $load->id])->assertFormFieldDisabled('early_access');

    loyaltyProgram(false);
    Livewire::test(CreateLoad::class)->assertFormFieldHidden('early_access');
});

it('says that nothing was done when the request was settled while its window was open', function (): void {
    $request = chosenReward();
    $list = Livewire::test(ListLoyaltyRequests::class)->mountAction(TestAction::make('approve')->table($request));
    app(SettleReward::class)->refuse($request, Origin::staff($this->office), 'رُفض من زميل');

    $list->callMountedAction()->assertNotified(__('admin.actions.stale'));
    expect($request->refresh()->status)->toBe(RewardStatus::Refused);
});
