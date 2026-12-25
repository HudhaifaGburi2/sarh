<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The language someone writes or chooses in the bot, also before they have an account (ADR 0022). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', fn (Blueprint $table) => $table->string('locale', 2)->nullable()->after('user_id'));
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', fn (Blueprint $table) => $table->dropColumn('locale'));
    }
};
