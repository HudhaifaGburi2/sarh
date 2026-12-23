<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orders, load announcements and shipments (ADR 0012). One shipment is one truck with one
 * load. The database itself refuses what must never happen, even when two people press at the
 * same second: more trucks than places, and a driver or truck on two trips.
 */
return new class extends Migration
{
    /** App\Enums\ShipmentStatus::live(): the driver and the truck are busy. */
    private const LIVE = "'assigned','at_loading','loaded','departed','at_border','customs_cleared','in_transit','arrived'";

    public function up(): void
    {
        // What a merchant bought: made from their request once the offer is agreed.
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->foreignId('merchant_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('quote_request_id')->nullable()->constrained()->restrictOnDelete();
            // Our contract's number, when there is one.
            $table->string('contract_reference', 40)->nullable();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('quantity_kg');
            $table->foreignId('destination_site_id')->constrained('sites')->restrictOnDelete();
            $table->string('incoterm', 10)->nullable();
            $table->string('status', 16)->default('confirmed')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // One announcement is one round of trucks. Drivers know it by its number, which is the id.
        Schema::create('loads', function (Blueprint $table): void {
            $table->id()->from(101);
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('loading_site_id')->constrained('sites')->restrictOnDelete();
            $table->foreignId('destination_site_id')->constrained('sites')->restrictOnDelete();
            // The whole deal, shown to drivers; it does not decide the number of trucks.
            $table->unsignedBigInteger('total_quantity_kg')->nullable();
            $table->boolean('show_total_quantity')->default(true);
            $table->unsignedSmallInteger('trucks_needed');
            $table->unsignedSmallInteger('trucks_taken')->default(0);
            $table->unsignedInteger('planned_kg_per_truck');
            $table->decimal('driver_fee', 12, 2)->nullable();
            $table->char('driver_fee_currency', 3)->default('USD');
            $table->date('loading_from');
            $table->date('loading_to');
            $table->string('audience', 16)->default('all');
            $table->string('status', 16)->default('draft');
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->timestamp('filled_at')->nullable();
            // How long a full announcement stays on the drivers' screen.
            $table->unsignedSmallInteger('show_full_hours')->default(48);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'publish_at']);
        });
        DB::statement('ALTER TABLE loads ADD CONSTRAINT loads_places CHECK (trucks_taken <= trucks_needed)');
        DB::statement('ALTER TABLE loads ADD CONSTRAINT loads_window CHECK (loading_to >= loading_from)');

        // Only for a load announced to chosen drivers.
        Schema::create('driver_load', function (Blueprint $table): void {
            $table->foreignId('load_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->primary(['load_id', 'driver_id']);
        });

        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            // SH-261208-7K4Q: the last part is random, so nobody can guess another shipment.
            $table->string('tracking_no', 20)->unique();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('load_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('loading_site_id')->constrained('sites')->restrictOnDelete();
            $table->foreignId('destination_site_id')->constrained('sites')->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            // As they were when the driver took the load, so history stays right.
            $table->string('plate', 40)->nullable();
            $table->string('trailer_plate', 30)->nullable();
            $table->foreignId('carrier_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('status', 20)->default('planned');
            $table->unsignedInteger('planned_kg');
            $table->date('planned_loading_on')->nullable();
            $table->decimal('driver_fee', 12, 2)->nullable();
            $table->char('driver_fee_currency', 3)->default('USD');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('departed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            // Empty, so not compared, once the trip is over.
            $table->unsignedBigInteger('active_driver_id')->nullable()->storedAs('IF(status IN ('.self::LIVE.'), driver_id, NULL)')->unique();
            $table->unsignedBigInteger('active_vehicle_id')->nullable()->storedAs('IF(status IN ('.self::LIVE.'), vehicle_id, NULL)')->unique();
            $table->index(['status', 'planned_loading_on']);
        });

        // A driver on a load: waiting, offered a place that came free, or holding one. A row
        // that has ended stays, for the count of late cancellations.
        Schema::create('load_places', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('load_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('shipment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('status', 16);
            $table->timestamp('offer_expires_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->boolean('is_late')->default(false);
            $table->string('source', 16);
            // The driver, their company's dispatcher, or staff.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unsignedBigInteger('live_driver_id')->nullable()->storedAs("IF(status IN ('waiting','offered','taken'), driver_id, NULL)");
            $table->unique(['load_id', 'live_driver_id']);
            $table->index(['load_id', 'status', 'id']);
            $table->index(['status', 'offer_expires_at']);
        });

        // What happened on a trip. Rows are only ever added (App\Models\ShipmentEvent).
        Schema::create('shipment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->restrictOnDelete();
            $table->string('type', 24);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->foreignId('site_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source', 16);
            $table->string('note', 500)->nullable();
            // When it happened, as the phone says, and when we heard of it.
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['shipment_id', 'occurred_at']);
        });

        // An action sent twice (a double tap, a phone that was offline, a repeated WhatsApp
        // delivery) is done once: App\Support\Once.
        Schema::create('client_actions', function (Blueprint $table): void {
            $table->string('key', 128)->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('action', 40);
            $table->nullableMorphs('subject');
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['client_actions', 'shipment_events', 'load_places', 'shipments', 'driver_load', 'loads', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
