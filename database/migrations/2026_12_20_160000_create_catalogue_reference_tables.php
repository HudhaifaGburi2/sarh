<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference data the catalogue points at: spec definitions, packing types and markets.
 * Translatable columns are JSON ({"ar": "…", "en": "…"}), LONGTEXT on MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spec_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->json('label');
            $table->string('unit', 32)->nullable();
            $table->string('test_method', 64)->nullable();
            $table->string('group', 16)->index();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('packing_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('icon', 32)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('markets', function (Blueprint $table) {
            $table->id();
            $table->char('country_iso3', 3)->unique();
            $table->json('name');
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('markets');
        Schema::dropIfExists('packing_types');
        Schema::dropIfExists('spec_definitions');
    }
};
