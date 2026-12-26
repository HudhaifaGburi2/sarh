<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Bitumen, sulfur and crude oil: what a category of the catalogue holds, and what a driver carries (ADR 0024). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', fn (Blueprint $table) => $table->string('family', 16)->nullable()->index()->after('product_color'));
        Schema::table('drivers', fn (Blueprint $table) => $table->json('carries')->nullable()->after('is_available'));

        foreach (['bitumen', 'sulfur'] as $family) {
            DB::table('product_categories')->where('slug', $family)->orWhere('product_color', $family)->update(['family' => $family]);
        }

        DB::table('product_categories')->whereIn('slug', ['crude-oil', 'crude'])->update(['family' => 'crude_oil']);
    }

    public function down(): void
    {
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn('carries'));
        Schema::table('product_categories', function (Blueprint $table): void {
            $table->dropIndex(['family']);
            $table->dropColumn('family');
        });
    }
};
