<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The drivers' loyalty program (ADR 0017). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_rewards', function (Blueprint $table): void {
            $table->id();
            $table->string('name_ar', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('kind', 20);
            $table->unsignedInteger('points');
            $table->decimal('cost_usd', 10, 2)->comment('our real cost, for the report');
            $table->unsignedInteger('stock')->nullable()->comment('null = no limit');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('loyalty_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loyalty_reward_id')->constrained();
            $table->unsignedInteger('points')->comment('as it was when asked for');
            $table->decimal('cost_usd', 10, 2);
            $table->string('status', 20)->default('requested');
            $table->string('note')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamp('given_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        // Only added to. The balance is the sum, and a mistake is put right with a new line.
        Schema::create('loyalty_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete()->comment('who drove, also for a cargo company');
            $table->string('reason', 20);
            $table->integer('points');
            $table->foreignId('shipment_id')->nullable()->constrained();
            $table->foreignId('invited_driver_id')->nullable()->unique()->constrained('drivers')->nullOnDelete();
            $table->foreignId('loyalty_request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            // Once for each trip and reason, and one way back for each reward.
            $table->unique(['shipment_id', 'reason']);
            $table->unique(['loyalty_request_id', 'reason']);
            $table->index(['driver_id', 'id']);
        });

        Schema::table('drivers', function (Blueprint $table): void {
            $table->string('invite_code', 12)->nullable()->unique();
            $table->foreignId('invited_by_id')->nullable()->constrained('drivers')->nullOnDelete();
        });

        Schema::table('loads', function (Blueprint $table): void {
            $table->boolean('early_access')->default(false);
            $table->timestamp('public_at')->nullable()->comment('when drivers of every level may take it; null = from the start');
        });
    }

    public function down(): void
    {
        Schema::table('loads', fn (Blueprint $table) => $table->dropColumn(['early_access', 'public_at']));
        Schema::table('drivers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('invited_by_id');
            $table->dropColumn('invite_code');
        });
        Schema::dropIfExists('loyalty_entries');
        Schema::dropIfExists('loyalty_requests');
        Schema::dropIfExists('loyalty_rewards');
    }
};
