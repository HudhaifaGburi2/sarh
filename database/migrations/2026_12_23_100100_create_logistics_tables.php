<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Companies we work with, their sites, and drivers with their trucks (ADR 0009). Photos of
 * documents are in the media table, on the private disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Merchants, manufacturers and cargo companies (carriers).
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 16)->index();
            $table->string('name', 190);
            $table->char('country_iso3', 3);
            $table->string('registration_no', 60)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone_e164', 20)->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('organization_user', function (Blueprint $table): void {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16)->default('member');
            $table->timestamps();

            $table->primary(['organization_id', 'user_id']);
        });

        // Manufacturer sites, borders, ports and customers' places. No company for a border.
        Schema::create('sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 16)->index();
            $table->string('name', 160);
            $table->char('country_iso3', 3);
            $table->string('city', 80)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone_e164', 20)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_site', function (Blueprint $table): void {
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['site_id', 'product_id']);
        });

        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            // The cargo company that owns it; null when the driver or someone else does.
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('ownership', 16)->default('driver');
            $table->string('owner_name', 160)->nullable();
            $table->char('plate_country_iso3', 3)->default('IRQ');
            $table->string('plate_number', 12);
            // Governorate code and letter together are العائدية, such as 22J.
            $table->string('plate_letter', 4)->default('');
            $table->string('plate_region_code', 4)->default('');
            $table->string('trailer_plate', 30)->nullable();
            $table->string('make', 60)->nullable();
            $table->string('colour', 40)->nullable();
            $table->unsignedSmallInteger('model_year')->nullable();
            $table->string('chassis_no', 30)->nullable()->unique();
            $table->string('registration_no', 40)->nullable();
            $table->date('registration_expires_on')->nullable()->index();
            $table->unsignedInteger('tank_capacity_l')->nullable();
            $table->boolean('is_heated')->nullable();
            $table->timestamps();

            $table->unique(['plate_country_iso3', 'plate_region_code', 'plate_letter', 'plate_number'], 'vehicles_plate_unique');
        });

        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            // Null: an independent driver. Set: works for a partner cargo company.
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('full_name', 190)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 120)->nullable();
            $table->string('governorate', 32)->nullable();
            $table->string('licence_class', 30)->nullable();
            $table->date('licence_expires_on')->nullable()->index();
            $table->date('passport_expires_on')->nullable()->index();
            $table->string('status', 16)->default('draft')->index();
            $table->string('rejection_reason', 500)->nullable();
            $table->boolean('is_available')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // Encrypted numbers live apart, so lists and searches never load them.
        Schema::create('driver_private_details', function (Blueprint $table): void {
            $table->foreignId('driver_id')->primary()->constrained()->cascadeOnDelete();
            $table->text('national_id')->nullable();
            // Keyed hash: finds a second registration of the same person without decrypting.
            $table->char('national_id_hash', 64)->nullable()->unique();
            $table->text('address')->nullable();
            $table->text('residence_card_no')->nullable();
            $table->text('licence_no')->nullable();
            $table->text('passport_no')->nullable();
            $table->timestamps();
        });

        Schema::create('driver_product', function (Blueprint $table): void {
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['driver_id', 'product_id']);
        });

        Schema::create('driver_destinations', function (Blueprint $table): void {
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->char('country_iso3', 3);
            $table->primary(['driver_id', 'country_iso3']);
        });

        // The placeholder column of step 5 becomes the merchant. Nothing has written to it yet.
        Schema::table('quote_requests', function (Blueprint $table): void {
            $table->renameColumn('client_id', 'organization_id');
        });
        Schema::table('quote_requests', function (Blueprint $table): void {
            $table->foreign('organization_id')->references('id')->on('organizations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quote_requests', fn (Blueprint $table) => $table->dropForeign(['organization_id']));
        Schema::table('quote_requests', fn (Blueprint $table) => $table->renameColumn('organization_id', 'client_id'));

        foreach (['driver_destinations', 'driver_product', 'driver_private_details', 'drivers', 'vehicles', 'product_site', 'sites', 'organization_user', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
