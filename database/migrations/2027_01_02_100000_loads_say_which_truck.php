<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jumbo bags and barrels go on a flatbed, liquids in a tank: a load says which truck it needs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loads', fn (Blueprint $table) => $table->string('truck_body', 20)->default('tank')->after('product_id'));
    }

    public function down(): void
    {
        Schema::table('loads', fn (Blueprint $table) => $table->dropColumn('truck_body'));
    }
};
