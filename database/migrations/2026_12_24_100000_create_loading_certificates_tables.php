<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The manufacturer's loading certificate, البوجر (ADR 0013): its number, date, weight and seals,
 * the photos the driver sends, and the Excel files the manufacturers fill in. The database
 * itself refuses a number or a seal used twice at the same manufacturer.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Liquids only: kilograms in a litre as loaded. A weight and a volume that do not fit are a typing mistake.
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('density_min', 5, 3)->nullable();
            $table->decimal('density_max', 5, 3)->nullable();
        });

        // Photos of the papers of a trip. The photo itself is in the media table, on the private disk.
        Schema::create('shipment_papers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('status', 16)->default('queued');
            // Why it was not read, in a word for us.
            $table->string('reason', 190)->nullable();
            // What was read from it, encrypted, as it stands on the paper.
            $table->text('values')->nullable();
            $table->json('problems')->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('source', 16);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['shipment_id', 'kind', 'id']);
        });

        // One Excel file from a manufacturer, with what became of each row.
        Schema::create('sheet_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('loading_site_id')->constrained('sites')->restrictOnDelete();
            $table->string('file_name', 190);
            $table->string('path', 190);
            $table->unsignedSmallInteger('confirmed')->default(0);
            $table->unsignedSmallInteger('needs_review')->default(0);
            $table->unsignedSmallInteger('refused')->default(0);
            $table->unsignedSmallInteger('unchanged')->default(0);
            $table->json('rows');
            $table->string('source', 16);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('loading_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->restrictOnDelete();
            // Whose numbers these are: "org:12", or "site:5" when the site has no company.
            $table->string('issuer', 24);
            $table->string('certificate_no', 60)->nullable();
            $table->date('issued_on')->nullable();
            // As the manufacturer wrote them, to compare with the trip.
            $table->string('driver_name', 160)->nullable();
            $table->string('plate', 60)->nullable();
            $table->string('product', 120)->nullable();
            $table->string('consignee', 190)->nullable();
            $table->unsignedInteger('volume_l')->nullable();
            $table->unsignedInteger('net_kg')->nullable();
            $table->json('seals');
            $table->timestamp('left_at')->nullable();
            // Every column of the manufacturer's row, also the ones we do not know.
            $table->json('raw')->nullable();
            // The manufacturer's own row, typed by staff, or only read from the driver's photo.
            $table->string('basis', 16);
            $table->string('status', 16)->default('needs_review');
            $table->json('problems');
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('sheet_import_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            // One for each trip, and one trip for each number. A void one does not count.
            $table->unsignedBigInteger('live_shipment_id')->nullable()->storedAs("IF(status = 'void', NULL, shipment_id)")->unique();
            $table->string('confirmed_no', 60)->nullable()->storedAs("IF(status = 'confirmed', certificate_no, NULL)");
            $table->unique(['issuer', 'confirmed_no']);
            $table->index(['status', 'id']);
            $table->index('certificate_no');
        });

        // The seals of confirmed certificates: a seal closes one tank, once.
        Schema::create('certificate_seals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('loading_certificate_id')->constrained()->cascadeOnDelete();
            $table->string('issuer', 24);
            $table->string('seal_no', 60);
            $table->unique(['issuer', 'seal_no']);
        });
    }

    public function down(): void
    {
        foreach (['certificate_seals', 'loading_certificates', 'sheet_imports', 'shipment_papers'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['density_min', 'density_max']));
    }
};
