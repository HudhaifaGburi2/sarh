<?php

use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Enums\PlaceStatus;
use App\Enums\ShipmentStatus;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\RunLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Shipments\MoveShipment;
use App\Support\Origin;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/*
 * Many drivers press at the same second. Each press is a real process with its own database
 * connection, so the data is really committed here and the next test migrates again.
 */

beforeEach(fn () => DB::commit());
afterEach(fn () => RefreshDatabaseState::$migrated = false);

/**
 * @param  list<array{0: Load, 1: list<int|string>}>  $presses  a load and driver ids, for each process
 * @return list<string>
 */
function pressTogether(array $presses, string $key = '-'): array
{
    $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'QUEUE_CONNECTION' => 'null', 'CACHE_STORE' => 'array'];
    $start = (string) (microtime(true) + 2.5);

    return collect($presses)
        ->map(fn (array $press): InvokedProcess => Process::env($env)->path(base_path())->timeout(60)
            ->start([PHP_BINARY, 'tests/Support/take-place.php', (string) $press[0]->id, $start, $key, ...array_map(strval(...), $press[1])]))
        ->flatMap(function (InvokedProcess $process): array {
            $result = $process->wait();
            expect($result->exitCode())->toBe(0, $result->errorOutput().$result->output());

            return explode("\n", trim($result->output()));
        })->all();
}

/** Another person's connection, which soon gives up when it has to wait. */
function someoneElse(): Connection
{
    config(['database.connections.someone_else' => config('database.connections.'.config('database.default'))]);
    DB::connection('someone_else')->statement('SET SESSION innodb_lock_wait_timeout = 1');

    return DB::connection('someone_else');
}

it('gives five places to thirty drivers who press together', function () {
    $load = Load::factory()->open(5)->create();
    $drivers = array_map(fn (): int => driverFor($load)->id, range(1, 30));

    $answers = array_count_values(pressTogether(array_map(fn (array $ids): array => [$load, $ids], array_chunk($drivers, 3))));

    expect($answers)->toEqualCanonicalizing(['taken' => 5, 'full' => 25])
        ->and($load->refresh()->only('trucks_taken', 'status'))->toBe(['trucks_taken' => 5, 'status' => LoadStatus::Filled])
        ->and($load->places()->where('status', PlaceStatus::Taken)->distinct()->count('driver_id'))->toBe(5)
        ->and(Shipment::query()->live()->count())->toBe(5);
});

it('does a tap that arrives five times at once only once', function () {
    $load = Load::factory()->open(5)->create();
    $driver = driverFor($load);

    expect(pressTogether(array_fill(0, 5, [$load, [$driver->id]]), 'same-tap'))->toBe(array_fill(0, 5, 'taken'))
        ->and($load->refresh()->trucks_taken)->toBe(1)
        ->and(Shipment::query()->count())->toBe(1);
});

it('gives one driver one trip when two loads are taken at once', function () {
    [$first, $second] = Load::factory()->open(5)->count(2)->create()->all();
    $driver = driverFor($first);
    $driver->products()->attach($second->product_id);

    // Two loads, so two locks: only the database's own rule stands between them.
    expect(pressTogether([[$first, [$driver->id]], [$second, [$driver->id]]]))->toEqualCanonicalizing(['taken', 'busy'])
        ->and(Shipment::query()->count())->toBe(1)
        ->and((int) Load::query()->sum('trucks_taken'))->toBe(1);
});

it('does not hold up the drivers of another load', function (string $action) {
    [$load, $other] = Load::factory()->open(1)->count(2)->create()->all();
    [$driver, $next] = [driverFor($load), driverFor($other)];

    DB::beginTransaction();
    app($action)($load, $driver, asDriver($driver));
    $wrote = rescue(fn (): bool => someoneElse()->table('load_places')->insert([
        'load_id' => $other->id, 'driver_id' => $next->id, 'vehicle_id' => $next->vehicle_id, 'status' => 'waiting', 'source' => 'app',
    ]), false, report: false);
    DB::rollBack();

    expect($wrote)->toBeTrue();
})->with(['takes a place' => AcceptLoad::class, 'waits' => JoinWaitingList::class]);

it('gives the first trucks of one order to drivers who press together', function () {
    $order = Order::factory()->create();
    $presses = Load::factory()->open(1)->count(8)->create(['order_id' => $order->id, 'product_id' => $order->product_id])
        ->map(fn (Load $load): array => [$load, [driverFor($load)->id]])->all();

    expect(pressTogether($presses))->toBe(array_fill(0, 8, 'taken'))
        ->and($order->refresh()->status)->toBe(OrderStatus::InProgress);
});

it('leaves no truck behind when an order is cancelled while drivers press', function () {
    $order = Order::factory()->create();
    $loads = Load::factory()->open(6)->count(3)->create(['order_id' => $order->id, 'product_id' => $order->product_id]);
    $presses = $loads->flatMap(fn (Load $load): array => [[$load, [driverFor($load)->id, driverFor($load)->id]], [$load, [driverFor($load)->id, driverFor($load)->id]]]);
    $answers = array_count_values(pressTogether([...$presses->take(3), [$loads[0], ['cancel-order']], ...$presses->skip(3)]));

    expect($answers['cancelled'])->toBe(1)->and(array_diff(array_keys($answers), ['cancelled', 'taken', 'closed', 'order_closed']))->toBe([])
        ->and($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and(Load::query()->where('status', '!=', LoadStatus::Cancelled)->count())->toBe(0)
        ->and(Shipment::query()->where('status', '!=', ShipmentStatus::Cancelled)->count())->toBe(0);
});

it('never calls off a truck whose certificate photo comes at that moment', function () {
    $load = Load::factory()->open(1)->create();
    $trip = app(AcceptLoad::class)($load, $driver = driverFor($load), asDriver($driver))->shipment;
    app(MoveShipment::class)($trip, ShipmentStatus::AtLoading, asDriver($driver));
    $phone = someoneElse();
    $staff = Origin::staff(User::factory()->create());
    $sent = null;

    // The photo is written just after the load's papers were looked at.
    DB::listen(function (QueryExecuted $query) use (&$sent, $phone, $trip): void {
        if ($sent === null && $query->connectionName !== 'someone_else' && str_starts_with($query->sql, 'select * from `shipment_papers`')) {
            $sent = rescue(fn (): bool => $phone->table('shipment_papers')->insert(['shipment_id' => $trip->id, 'kind' => 'certificate', 'status' => 'queued', 'source' => 'app']), false, report: false);
        }
    });
    app(RunLoad::class)->cancel($load, $staff, 'test');

    // Either the photo was first and the trip goes on, or the load was and the photo has to wait.
    expect($sent)->not->toBeNull()
        ->and($trip->refresh()->status === ShipmentStatus::Cancelled)->toBe(! $sent);
});

it('does not hold up the certificate of another truck', function () {
    [$trip, $other] = Shipment::factory()->driven(ShipmentStatus::AtLoading)->count(2)->create()->all();
    $waiting = giveCertificate($other, ['netKg' => 1000]);

    DB::beginTransaction();
    giveCertificate($trip, ['seals' => ['5001', '5002']]);
    $wrote = rescue(fn (): bool => someoneElse()->table('certificate_seals')->insert(['loading_certificate_id' => $waiting->id, 'issuer' => $waiting->issuer, 'seal_no' => '1001']), false, report: false);
    DB::rollBack();

    expect($wrote)->toBeTrue();
});
