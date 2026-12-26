<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** البرقية (ADR 0030): the drivers put forward for a factory's security permit, for one trader and one axis. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permit_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 30)->unique();
            // Null: our own stock.
            $table->foreignId('merchant_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignId('loading_site_id')->constrained('sites')->restrictOnDelete();
            $table->string('axis', 20);
            $table->string('status', 20)->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['loading_site_id', 'axis', 'merchant_id']);
        });

        Schema::create('permit_names', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('permit_list_id')->constrained()->cascadeOnDelete();
            $table->string('full_name', 190);
            $table->string('plate', 40)->nullable();
            // Also how a driver is recognised: many of them have no account until the permit is given.
            $table->char('national_id_hash', 64)->nullable()->index();
            $table->longText('details');
            $table->timestamp('refused_at')->nullable();
            $table->string('problem', 300)->nullable();
            $table->timestamps();
            $table->unique(['permit_list_id', 'national_id_hash']);
        });

        Schema::table('sites', function (Blueprint $table): void {
            $table->boolean('needs_permit')->default(false)->after('type');
            $table->string('axis', 20)->nullable()->after('needs_permit');
        });
        Schema::table('orders', fn (Blueprint $table) => $table->string('trucks_by', 20)->default('us')->after('loading_site_id'));
        Schema::table('drivers', fn (Blueprint $table) => $table->boolean('via_trader')->default(false)->after('status'));
    }

    public function down(): void
    {
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn('via_trader'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('trucks_by'));
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn(['needs_permit', 'axis']));
        Schema::dropIfExists('permit_names');
        Schema::dropIfExists('permit_lists');
    }
};
