<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A driver may be paid by the ton that the factory's scale (القبان) shows (ADR 0020). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['loads', 'shipments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                // For one ton. Empty: one amount for the whole trip.
                $table->decimal('driver_rate', 10, 2)->nullable()->after('driver_fee');
            });
        }
        // Weighed less than planned after an advance, a trip by the ton can have been paid too much.
        DB::statement('ALTER TABLE shipments DROP CONSTRAINT IF EXISTS shipments_driver_paid');
        DB::statement('ALTER TABLE shipments ADD CONSTRAINT shipments_driver_paid CHECK (driver_paid >= 0 AND (driver_rate IS NOT NULL OR driver_paid <= COALESCE(driver_fee, 0)))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE shipments DROP CONSTRAINT IF EXISTS shipments_driver_paid');
        foreach (['loads', 'shipments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('driver_rate');
            });
        }
        DB::statement('ALTER TABLE shipments ADD CONSTRAINT shipments_driver_paid CHECK (driver_paid >= 0 AND driver_paid <= COALESCE(driver_fee, 0))');
    }
};
