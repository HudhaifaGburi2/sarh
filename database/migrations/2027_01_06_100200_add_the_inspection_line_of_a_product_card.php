<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One line on a product's card about inspection reports (ADR 0025). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', fn (Blueprint $table) => $table->json('inspection')->nullable()->after('description'));
    }

    public function down(): void
    {
        Schema::table('product_categories', fn (Blueprint $table) => $table->dropColumn('inspection'));
    }
};
