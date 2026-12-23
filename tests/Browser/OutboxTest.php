<?php

/*
 * A trip on a bad line: answers that are not ours, a line that hangs, a phone that closes the
 * app's store or puts its clock right. No step or photo may be lost (docs/adr/0015, 2).
 */

use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\Product;
use App\Models\Shipment;

/** The app's own state. */
const DRIVER_APP = '[...document.querySelectorAll("[x-data]")].map((part) => part._x_dataStack?.[0]).find((data) => data && "waiting" in data)';

beforeEach(function (): void {
    config(['sarh.features.driver_app' => true]);
    demoCatalogue();
    fakePaperReader();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['reading_consent_at' => now()]);
    $this->trip = Shipment::factory()->driven(ShipmentStatus::Assigned, $driver)
        ->create(['product_id' => Product::query()->where('slug', '60-70')->value('id')])->load('driver.user');
    $this->actingAs($driver->user);
});

/** Everything the phone sends is answered by somebody else, as by a proxy, until phoneOnline(). */
function answeredBy(mixed $page, int $status, string $body): mixed
{
    $answer = json_encode($body).", { status: {$status} }";
    $page->script("(() => { window.realFetch ??= window.fetch; window.fetch = async (url, options) => options.method === 'POST' ? new Response({$answer}) : window.realFetch(url, options); })()");

    return $page;
}

it('keeps a step on the phone also after the browser closed the store', function () {
    $page = phoneOffline(driverAt('trip'));
    $page->script('(() => { const real = IDBDatabase.prototype.transaction; let closed = null; IDBDatabase.prototype.transaction = function (...given) { closed ??= this; if (closed === this) throw new DOMException("closing", "InvalidStateError"); return real.apply(this, given); }; })()');
    $page->click('[data-step]')->wait(1)->assertPresent('[data-status="at_loading"]');

    // Closed and opened again: only what is in the store is left.
    driverAt('trip', 'ar', $page)->wait(1);
    expect($this->trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
});
