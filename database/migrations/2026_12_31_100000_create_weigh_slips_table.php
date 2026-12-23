<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** القبان: the slip of the factory's scale, with the weight that was really loaded (ADR 0019). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weigh_slips', function (Blueprint $table): void {
            $table->id();
            // One truck is weighed once for a trip.
            $table->foreignId('shipment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('slip_no', 60)->nullable();
            $table->date('weighed_on')->nullable();
            // As written on the slip, to compare with the trip.
            $table->string('driver_name', 160)->nullable();
            $table->string('plate', 60)->nullable();
            $table->unsignedInteger('empty_kg')->nullable();
            $table->unsignedInteger('total_kg')->nullable();
            $table->unsignedInteger('net_kg')->nullable();
            // Until a person confirmed it, it is only what was read from the photo.
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index('slip_no');
            $table->index('confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weigh_slips');
    }
};
