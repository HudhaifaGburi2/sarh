<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The prices sent for a request (ADR 0035). A corrected price is a new row: what the client read stays.
        Schema::create('quote_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('revision')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('price_per_ton', 14, 2);
            $table->char('currency', 3);
            $table->decimal('quantity_mt', 12, 2);
            $table->string('incoterm', 3)->nullable();
            $table->string('place', 160)->nullable();
            $table->string('payment_terms', 20)->nullable();
            $table->date('valid_until');
            $table->string('note', 500)->nullable();
            $table->string('language', 5);
            // As the client read it, whatever the template says later.
            $table->text('body');
            $table->timestamps();

            $table->unique(['quote_request_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_offers');
    }
};
