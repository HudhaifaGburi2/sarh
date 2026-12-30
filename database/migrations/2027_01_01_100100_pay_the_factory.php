<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What we owe a factory for each truck, by its net weight, and what we paid it. All in US dollars (ADR 0020). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loads', function (Blueprint $table): void {
            // The factory's price for one ton. Drivers and customers never see it.
            $table->decimal('factory_rate', 10, 2)->nullable();
        });
        Schema::table('shipments', function (Blueprint $table): void {
            $table->decimal('factory_rate', 10, 2)->nullable();
            // Iron and packing of jumbo bags and barrels, taken off for the factory alone.
            $table->unsignedInteger('factory_less_kg')->default(0);
            // Null until the weight is confirmed.
            $table->decimal('factory_due', 12, 2)->nullable();
        });

        // Factories are paid for several trucks at once, or before loading. A mistake is voided, never changed or deleted.
        Schema::create('factory_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 16);
            $table->string('reference', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->date('paid_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['site_id', 'paid_on']);
        });
        DB::statement('ALTER TABLE factory_payments ADD CONSTRAINT factory_payments_amount CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_payments');
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropColumn(['factory_rate', 'factory_less_kg', 'factory_due']);
        });
        Schema::table('loads', function (Blueprint $table): void {
            $table->dropColumn('factory_rate');
        });
    }
};
