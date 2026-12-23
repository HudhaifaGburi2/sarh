<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The end of a trip (ADR 0014): what arrived, what the driver was paid, and where the truck was
 * on the way. The database itself refuses to pay a driver more than the fee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            // What the customer received. Empty when nobody weighed it.
            $table->unsignedInteger('received_kg')->nullable();
            $table->boolean('seals_intact')->nullable();
            $table->string('delivery_note', 500)->nullable();
            $table->timestamp('delivery_confirmed_at')->nullable();
            $table->foreignId('delivery_confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            // The sum of the payments that count, kept here for the lists.
            $table->decimal('driver_paid', 12, 2)->default(0);
            // When the whole fee was paid.
            $table->timestamp('driver_paid_at')->nullable();
        });
        DB::statement('ALTER TABLE shipments ADD CONSTRAINT shipments_driver_paid CHECK (driver_paid >= 0 AND driver_paid <= COALESCE(driver_fee, 0))');

        // Money that was handed over. A mistake is voided, never changed or deleted.
        Schema::create('driver_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('method', 16);
            // The transfer's number, or the receipt's.
            $table->string('reference', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->date('paid_on');
            $table->string('source', 16);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['paid_on', 'id']);
        });
        DB::statement('ALTER TABLE driver_payments ADD CONSTRAINT driver_payments_amount CHECK (amount > 0)');

        // Where the truck was. Forgotten 90 days after the trip (trips:forget).
        Schema::create('shipment_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->string('source', 16);
            $table->timestamp('recorded_at');

            $table->index(['shipment_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_locations');
        Schema::dropIfExists('driver_payments');
        DB::statement('ALTER TABLE shipments DROP CONSTRAINT IF EXISTS shipments_driver_paid');
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_confirmed_by');
            $table->dropColumn(['received_kg', 'seals_intact', 'delivery_note', 'delivery_confirmed_at', 'driver_paid', 'driver_paid_at']);
        });
    }
};
