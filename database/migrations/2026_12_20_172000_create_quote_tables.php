<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daily counters for references such as QR-20261220-0042 (one row per prefix and day).
        Schema::create('reference_counters', function (Blueprint $table): void {
            $table->string('key', 32)->primary();
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();
        });

        Schema::create('quote_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('locale', 5);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // What the customer saw when asking: name, grade, standard, key specs, photo.
            $table->json('product_snapshot')->nullable();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();

            $table->string('customer_name', 120);
            $table->string('company', 160);
            $table->char('country_iso3', 3);
            $table->string('city', 120)->nullable();
            $table->string('destination_port', 120)->nullable();
            $table->string('phone_e164', 20);
            $table->string('email', 190)->nullable();
            $table->decimal('quantity_mt', 12, 2);
            $table->string('packing_key', 40)->nullable();
            $table->string('incoterm', 3)->nullable();
            $table->string('delivery_window', 7)->nullable(); // YYYY-MM
            $table->string('payment_terms', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('consent_at');

            $table->string('status', 20)->default('new')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            $table->string('source_url', 500)->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('whatsapp_opened_at')->nullable();
            // Phase 3 client portal; no foreign key until the clients table exists.
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->timestamps();

            $table->index('created_at');
            $table->index('country_iso3');
            $table->index('phone_e164');
        });

        Schema::create('quote_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_notes');
        Schema::dropIfExists('quote_requests');
        Schema::dropIfExists('reference_counters');
    }
};
