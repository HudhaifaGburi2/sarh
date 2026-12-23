<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Papers read from a photo (ADR 0010), and the rows of the paper form that had no column. */
return new class extends Migration
{
    private const ROWS = ['neighbourhood', 'national_id_issuer', 'civil_register', 'mother_name', 'wife_name', 'ration_card_no', 'residence_address', 'residence_card_issuer', 'form_phone'];

    public function up(): void
    {
        Schema::create('driver_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('document', 32);
            // The photo that was read; a newer photo makes the answer worthless.
            $table->unsignedBigInteger('media_id');
            $table->string('status', 16)->default('queued');
            $table->string('reason', 190)->nullable();
            $table->string('model', 60)->nullable();
            // Encrypted, and emptied when the driver confirms.
            $table->text('values')->nullable();
            $table->json('problems')->nullable();
            $table->json('corrected')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['driver_id', 'document']);
        });

        // Encrypted, like the rest of this table.
        Schema::table('driver_private_details', function (Blueprint $table): void {
            foreach (self::ROWS as $row) {
                $table->text($row)->nullable();
            }
        });

        Schema::table('drivers', function (Blueprint $table): void {
            $table->timestamp('reading_consent_at')->nullable()->after('consent_at');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn('reading_consent_at'));
        Schema::table('driver_private_details', fn (Blueprint $table) => $table->dropColumn(self::ROWS));
        Schema::dropIfExists('driver_readings');
    }
};
