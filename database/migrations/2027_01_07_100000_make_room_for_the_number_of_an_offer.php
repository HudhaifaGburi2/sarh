<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SO-20261219-THA-000003-O is longer than QR-20261220-0042 (ADR 0027). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_requests', fn (Blueprint $table) => $table->string('reference', 32)->change());
    }

    /** Stays wide: a shorter column would cut the numbers that were given. */
    public function down(): void {}
};
