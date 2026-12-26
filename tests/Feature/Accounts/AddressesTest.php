<?php

/* What stands in the addresses of the accounts, and that no address opens what is another's (ADR 0032). */

use App\Enums\OrganizationType;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Livewire\Account\Groups;
use App\Livewire\Account\Orders;
use App\Livewire\Account\Permits;
use App\Models\CustomsClearance;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\Site;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    openPhoneLogin();
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
    Storage::fake('local');
});

it('gives every company a random code that ends with the letter of its type', function (OrganizationType $type, string $letter) {
    [$one, $two] = Organization::factory()->count(2)->create(['type' => $type]);
    expect($one->code)->toMatch('/^[a-z][a-z0-9]{9}'.$letter.'$/')->not->toBe($two->code)
        ->and(route('account.page', [$one, 'orders']))->toEndWith("/account/{$one->code}/orders");
})->with([[OrganizationType::Merchant, 'c'], [OrganizationType::Manufacturer, 'f'], [OrganizationType::Carrier, 't'], [OrganizationType::Broker, 'b']]);

it('has a letter of its own for every type', function () {
    $letters = array_map(fn (OrganizationType $type): string => $type->letter(), OrganizationType::cases());
    expect($letters)->toBe(array_unique($letters));
});

it('changes only the letter when the type changes, and the old links still open', function () {
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant]);
    $before = $company->code;
    $company->update(['type' => OrganizationType::Carrier]);
    expect($company->refresh()->code)->toBe(substr($before, 0, -1).'t');
    asPartner($company);
    $this->get("/ar/account/{$before}/loads")->assertOk();
});

it('has no number of ours in the address of any account page', function () {
    $broker = broker();
    $clearance = customsFile(borderTrip(), $broker);
    asPartner($broker);

    foreach (['account.page' => [$broker, 'clearances'], 'account.clearance' => [$broker, $clearance]] as $route => $with) {
        preg_match_all('~href="[^"]*/account/([^"]*)"~', (string) $this->get(route($route, $with))->assertOk()->getContent(), $links);
        expect($links[1])->not->toBeEmpty();
        foreach ($links[1] as $link) {
            expect(preg_match('~(^|/|-)\d+(/|$)~', $link))->toBe(0, $link);
        }
    }
});

it('leads links from before the codes to the page of today', function () {
    $merchant = Organization::factory()->create();
    $order = Order::factory()->create(['merchant_id' => $merchant->id]);
    $truck = Shipment::factory()->driven(ShipmentStatus::InTransit)->create(['order_id' => $order->id, 'product_id' => $order->product_id]);
    $old = "/ar/account/{$merchant->id}/trucks/{$truck->tracking_no}";
    $this->get($old)->assertRedirect(route('account'));

    asPartner($merchant);
    $this->get($old)->assertRedirect(route('account.truck', [$merchant, $truck->tracking_no]));
    $this->get("/ar/account/{$merchant->id}/requests")->assertRedirect(route('account.page', [$merchant, 'requests']));

    $broker = broker();
    $clearance = customsFile(borderTrip(), $broker);
    asPartner($broker);
    $this->get("/ar/account/{$broker->id}/clearances/{$clearance->id}")->assertRedirect(route('account.clearance', [$broker, $clearance]));
    $this->get("/ar/account/{$broker->id}/clearances/{$clearance->id}/pack")->assertRedirect(route('account.customs-pack', [$broker, $clearance]));
});

/** Every address of the accounts for one company, with its real papers and trucks: by code and by the number of before. */
function addressesOf(Organization $company, ?Shipment $truck = null, ?CustomsClearance $file = null): array
{
    $made = [];
    foreach (['orders', 'requests', 'loads', 'trips', 'drivers', 'groups', 'permits', 'trucks', 'certificates', 'clearances'] as $page) {
        $made[] = "{$page}";
    }
    if ($truck) {
        array_push($made, "trucks/{$truck->tracking_no}", "trucks/{$truck->tracking_no}/receipt");
    }
    $rests = fn (string|int $clearance): array => $file ? ["clearances/{$clearance}", "clearances/{$clearance}/pack", "clearances/{$clearance}/declaration-{$file->papers()->sole()->public_id}", "clearances/{$clearance}/passport"] : [];

    return [
        ...array_map(fn (string $rest): string => "/ar/account/{$company->code}/{$rest}", [...$made, ...$rests((string) $file?->public_id)]),
        ...array_map(fn (string $rest): string => "/ar/account/{$company->id}/{$rest}", [...$made, ...$rests((string) $file?->id)]),
    ];
}

it('opens nothing of another company, whatever the address', function (OrganizationType $type) {
    // Theirs, with everything there is to open.
    $merchant = Organization::factory()->create();
    $order = Order::factory()->create(['merchant_id' => $merchant->id]);
    $truck = Shipment::factory()->driven(ShipmentStatus::Arrived)->create(['order_id' => $order->id, 'product_id' => $order->product_id]);
    $truck->papers()->create(['kind' => ShipmentPaperKind::Receipt, 'source' => 'admin'])->addMediaFromString('photo')->usingFileName('receipt.jpg')->toMediaCollection('photo', 'local');
    $broker = broker();
    $file = customsFile(borderTrip(), $broker);
    $file->papers()->create(['kind' => 'declaration', 'source' => 'admin']);
    $theirs = [...addressesOf($merchant, $truck), ...addressesOf($broker, null, $file)];
    foreach ([OrganizationType::Manufacturer, OrganizationType::Carrier] as $other) {
        $theirs = [...$theirs, ...addressesOf(Organization::factory()->create(['type' => $other]))];
    }

    // The owners do open them, so the addresses are real.
    asPartner($merchant);
    $this->get("/ar/account/{$merchant->code}/trucks/{$truck->tracking_no}/receipt")->assertOk();
    asPartner($broker);
    $this->get("/ar/account/{$broker->code}/clearances/{$file->public_id}/pack")->assertOk();

    // Mine, of the same kinds.
    $mine = Organization::factory()->create(['type' => $type]);
    asPartner($mine);
    foreach ($theirs as $address) {
        $this->get($address)->assertNotFound();
    }
    // Their truck and their file under my own code.
    foreach (["trucks/{$truck->tracking_no}", "trucks/{$truck->tracking_no}/receipt", "clearances/{$file->public_id}", "clearances/{$file->public_id}/pack", "clearances/{$file->public_id}/passport"] as $rest) {
        $this->get("/ar/account/{$mine->code}/{$rest}")->assertNotFound();
    }
    $this->get("/ar/account/{$mine->id}/clearances/{$file->id}")->assertNotFound();
})->with([OrganizationType::Merchant, OrganizationType::Manufacturer, OrganizationType::Carrier, OrganizationType::Broker]);

it('does not give another company\'s files to a button either', function () {
    $factory = Organization::factory()->create(['type' => OrganizationType::Manufacturer]);
    $theirs = Organization::factory()->create(['type' => OrganizationType::Manufacturer]);
    $site = Site::factory()->create(['organization_id' => $theirs->id]);
    $order = Order::factory()->create(['loading_site_id' => $site->id]);
    asPartner($factory);
    Livewire::test(Groups::class, ['company' => $theirs])->assertForbidden();
    Livewire::test(Permits::class, ['company' => $theirs])->assertForbidden();
    Livewire::test(Groups::class, ['company' => $factory])->call('download', $order->id)->assertNoFileDownloaded();
    Livewire::test(Orders::class, ['company' => $factory])->assertForbidden();
});
