<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The WhatsApp bot (ADR 0011): one row per chat, and every message in and out. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversations', function (Blueprint $table): void {
            $table->id();
            // One of the two is always known: people with a WhatsApp username may hide the phone.
            $table->string('phone_e164', 16)->nullable()->unique();
            $table->string('whatsapp_user_id', 160)->nullable()->unique();
            // A deleted account takes its chat with it.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // Where the chat is, only what the driver's file does not say. Never a personal value.
            $table->json('state')->nullable();
            $table->unsignedTinyInteger('misses')->default(0);
            $table->timestamp('last_inbound_at')->nullable();
            // Asked for a person, and not writing to the bot since.
            $table->timestamp('needs_person_at')->nullable()->index();
            $table->timestamp('loads_opt_out_at')->nullable();
            $table->timestamps();
        });

        Schema::create('message_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $table->string('direction', 3);
            // Stops a delivery repeated by Meta from being handled twice.
            $table->string('provider_message_id', 190)->nullable()->unique();
            // Stops one event from telling the driver twice.
            $table->string('dedupe_key', 120)->nullable()->unique();
            $table->string('kind', 24);
            $table->string('template', 60)->nullable();
            // What Meta charges by: service, utility, marketing.
            $table->string('category', 16)->nullable();
            // Encrypted. The payload is emptied once sent or handled, the text after 90 days.
            $table->text('body')->nullable();
            $table->mediumText('payload')->nullable();
            $table->string('status', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 190)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'direction', 'status']);
            $table->index(['direction', 'category', 'delivered_at']);
            $table->index(['status', 'updated_at']);
        });

        Schema::table('drivers', function (Blueprint $table): void {
            $table->string('consent_version', 20)->nullable()->after('reading_consent_at');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn('consent_version'));
        Schema::dropIfExists('message_log');
        Schema::dropIfExists('whatsapp_conversations');
    }
};
