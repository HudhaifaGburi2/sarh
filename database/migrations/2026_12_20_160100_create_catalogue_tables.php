<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product categories, products (grades) and their spec values. Images and documents
 * live in the media table (spatie/laravel-medialibrary).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 96)->unique();
            $table->json('name');
            $table->json('tagline')->nullable();
            $table->json('description')->nullable();
            $table->string('product_color', 16)->default('custom');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_published')->default(false)->index();
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('product_categories')->restrictOnDelete();
            $table->string('slug', 96);
            $table->json('name');
            $table->string('grade_code', 64)->nullable();
            $table->string('standard', 128)->nullable();
            $table->json('summary')->nullable();
            $table->json('description')->nullable();
            $table->json('origin')->nullable();
            $table->json('loading_ports')->nullable();
            $table->decimal('min_order_mt', 10, 2)->nullable();
            $table->json('packing_options')->nullable();
            $table->json('key_specs')->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_published')->default(false)->index();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['category_id', 'slug']);
        });

        Schema::create('product_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('spec_definition_id')->constrained()->restrictOnDelete();
            $table->decimal('value_min', 14, 4)->nullable();
            $table->decimal('value_max', 14, 4)->nullable();
            $table->json('value_text')->nullable();
            $table->boolean('is_typical')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'spec_definition_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_specs');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
