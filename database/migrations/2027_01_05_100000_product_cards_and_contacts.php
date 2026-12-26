<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a client chooses on a product's card, and one list of everyone who asked for a price (ADR 0025). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table): void {
            $table->json('choices')->nullable()->after('family');
            $table->json('packing_options')->nullable()->after('choices');
        });

        Schema::table('quote_requests', function (Blueprint $table): void {
            $table->foreignId('category_id')->nullable()->after('product_id')->constrained('product_categories')->nullOnDelete();
            $table->timestamp('offers_consent_at')->nullable()->after('consent_at');
        });

        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->string('phone_e164', 20)->unique();
            $table->string('name');
            $table->string('company')->nullable();
            $table->char('country_iso3', 3)->nullable()->index();
            $table->string('email')->nullable();
            $table->string('locale', 5)->default('ar');
            $table->timestamp('wants_offers_at')->nullable();
            $table->timestamp('whatsapp_confirmed_at')->nullable();
            $table->timestamp('last_request_at')->nullable()->index();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        DB::table('products')->select(['id', 'category_id'])->orderBy('id')->each(
            fn (object $product) => DB::table('quote_requests')->where('product_id', $product->id)->update(['category_id' => $product->category_id]),
        );

        // Everyone who asked before, as they wrote themselves the last time.
        DB::table('quote_requests')->where('status', '!=', 'spam')->orderBy('id')->each(function (object $quote): void {
            DB::table('contacts')->upsert([[
                'phone_e164' => $quote->phone_e164,
                'name' => $quote->customer_name,
                'company' => $quote->company,
                'country_iso3' => $quote->country_iso3,
                'email' => $quote->email,
                'locale' => $quote->locale,
                'whatsapp_confirmed_at' => $quote->utm_source === 'whatsapp' ? $quote->created_at : null,
                'last_request_at' => $quote->created_at,
                'created_at' => $quote->created_at,
                'updated_at' => $quote->created_at,
            ]], ['phone_e164'], ['name', 'company', 'country_iso3', 'last_request_at', 'updated_at',
                ...$quote->email ? ['email'] : [], ...$quote->utm_source === 'whatsapp' ? ['whatsapp_confirmed_at'] : []]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
        Schema::table('quote_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn('offers_consent_at');
        });
        Schema::table('product_categories', fn (Blueprint $table) => $table->dropColumn(['choices', 'packing_options']));
    }
};
