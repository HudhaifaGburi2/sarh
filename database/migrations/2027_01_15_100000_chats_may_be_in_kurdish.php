<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The code of Kurdish (Sorani), "ckb", has three letters (ADR 0034). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', fn (Blueprint $table) => $table->string('locale', 5)->nullable()->change());
    }

    public function down(): void
    {
        DB::table('whatsapp_conversations')->whereRaw('char_length(locale) > 2')->update(['locale' => null]);
        Schema::table('whatsapp_conversations', fn (Blueprint $table) => $table->string('locale', 2)->nullable()->change());
    }
};
