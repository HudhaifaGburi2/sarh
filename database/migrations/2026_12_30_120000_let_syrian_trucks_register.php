<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Flatbeds beside tank trucks, and drivers from Syria, who bring only flatbeds (ADR 0009). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table): void {
            $table->char('country_iso3', 3)->default('IRQ')->after('full_name');
        });
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->string('body', 20)->default('tank')->after('ownership');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('body'));
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn('country_iso3'));
    }
};
