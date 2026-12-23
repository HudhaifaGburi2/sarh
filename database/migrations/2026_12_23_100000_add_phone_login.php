<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One users table for everyone (ADR 0009): staff keep e-mail and password, drivers and
 * merchants have a phone number instead. Only adds and loosens, so the previous release
 * keeps working beside it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('phone_e164', 20)->nullable()->unique()->after('email');
            $table->timestamp('phone_verified_at')->nullable()->after('phone_e164');
            $table->string('locale', 5)->default('ar')->after('phone_verified_at');
            $table->timestamp('suspended_at')->nullable()->after('locale');
            $table->timestamp('last_login_at')->nullable()->after('suspended_at');
        });

        Schema::create('otp_challenges', function (Blueprint $table): void {
            $table->id();
            $table->string('phone_e164', 20);
            $table->string('channel', 16);
            // Keyed hash; the code itself is never stored.
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->timestamps();

            $table->index(['phone_e164', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
        // E-mail and password stay nullable: phone accounts may exist.
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['phone_e164']);
            $table->dropColumn(['phone_e164', 'phone_verified_at', 'locale', 'suspended_at', 'last_login_at']);
        });
    }
};
