<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Signing in with Google, and later with others (ADR 0031). The phone typed after it is kept apart from phones that are proven. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('linked_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            // The provider's own number of the account. An e-mail address can change hands.
            $table->string('subject', 191);
            $table->string('email')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'subject']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('given_phone_e164', 20)->nullable()->index()->after('phone_verified_at');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->boolean('contact_unproven')->default(false)->after('contact_phone_e164');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('contact_unproven'));
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['given_phone_e164']);
            $table->dropColumn('given_phone_e164');
        });
        Schema::dropIfExists('linked_identities');
    }
};
