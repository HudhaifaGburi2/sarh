<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Customs clearance, التخليص الكمركي (ADR 0018). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->string('licence_no', 60)->nullable()->comment('a customs broker\'s licence'));
        Schema::table('products', fn (Blueprint $table) => $table->string('hs_code', 12)->nullable()->comment('customs tariff number'));
        Schema::table('loads', fn (Blueprint $table) => $table->foreignId('border_site_id')->nullable()->comment('where its trucks leave the country')->constrained('sites'));
        Schema::table('shipments', fn (Blueprint $table) => $table->foreignId('border_site_id')->nullable()->constrained('sites'));

        // One file for a truck at one border in one direction.
        Schema::create('customs_clearances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained();
            $table->foreignId('border_site_id')->constrained('sites');
            $table->string('direction', 12);
            $table->foreignId('broker_id')->nullable()->comment('null = we clear it ourselves')->constrained('organizations');
            $table->string('declaration_no', 60)->nullable();
            $table->string('status', 16)->default('collecting');
            $table->string('remark', 500)->nullable()->comment('what customs asked, or why they refused');
            $table->decimal('usual_usd', 10, 2)->nullable()->comment('what this cost before, as set when the file was opened');
            $table->decimal('fee_usd', 10, 2)->nullable()->comment('what it cost now');
            // For the day customs open a link of their own.
            $table->string('external_ref', 120)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
            $table->unique(['shipment_id', 'border_site_id', 'direction']);
            $table->index(['broker_id', 'status']);
            $table->index(['status', 'cleared_at']);
        });

        // Papers we were given for customs. A contract is for every truck of its order, an invoice for one.
        Schema::create('customs_papers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customs_clearance_id')->nullable()->constrained();
            $table->foreignId('order_id')->nullable()->constrained();
            $table->string('kind', 24);
            $table->string('number', 80)->nullable();
            $table->string('source', 16);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE customs_papers ADD CONSTRAINT customs_papers_of CHECK ((customs_clearance_id IS NULL) <> (order_id IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('customs_papers');
        Schema::dropIfExists('customs_clearances');
        Schema::table('shipments', fn (Blueprint $table) => $table->dropConstrainedForeignId('border_site_id'));
        Schema::table('loads', fn (Blueprint $table) => $table->dropConstrainedForeignId('border_site_id'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('hs_code'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('licence_no'));
    }
};
