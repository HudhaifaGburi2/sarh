<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Migrations\SettingsMigrator;

/** A merchant can stop the news of their trucks, and staff can switch it off for all. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', fn (Blueprint $table) => $table->timestamp('updates_opt_out_at')->nullable());
        app(SettingsMigrator::class)->add('bot.merchant_news', true);
    }

    public function down(): void
    {
        app(SettingsMigrator::class)->deleteIfExists('bot.merchant_news');
        Schema::table('whatsapp_conversations', fn (Blueprint $table) => $table->dropColumn('updates_opt_out_at'));
    }
};
