<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What companies tell us when they register (ADR 0031): a factory about its loading site, a cargo company its trucks. What a factory supplies is in product_site already. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->string('governorate', 20)->nullable()->after('country_iso3')->index();
            // Products in the factory's own words that the catalogue does not have yet.
            $table->string('other_products', 300)->nullable()->after('contact_phone_e164');
            $table->unsignedSmallInteger('trucks_per_day')->nullable()->after('other_products');
            $table->json('truck_bodies')->nullable()->after('trucks_per_day');
            $table->string('loading_hours', 120)->nullable()->after('truck_bodies');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('fleet_size')->nullable()->after('licence_no');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('fleet_size'));

        Schema::table('sites', function (Blueprint $table): void {
            $table->dropIndex(['governorate']);
            $table->dropColumn(['governorate', 'other_products', 'trucks_per_day', 'truck_bodies', 'loading_hours']);
        });
    }
};
