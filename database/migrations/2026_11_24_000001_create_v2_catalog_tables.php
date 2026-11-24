<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('v2_products', function (Blueprint $table) {
            $table->id();
            $table->string('product_id')->unique();
            $table->string('source_dataset', 32);
            $table->string('source_url', 1024);
            $table->string('product_name', 512);
            $table->string('category', 64)->nullable()->index();
            $table->string('subcategory', 128)->nullable();
            $table->string('brand', 128)->nullable();
            $table->decimal('price_amount', 10, 2)->nullable()->index();
            $table->string('price_currency', 8)->nullable();
            $table->json('color_families')->nullable();
            $table->string('fit_type', 64)->nullable();
            $table->string('pattern', 64)->nullable();
            $table->json('style_tags')->nullable();
            $table->json('seasons')->nullable();
            $table->json('image_urls')->nullable();
            $table->text('care_notes')->nullable();
            $table->string('material_eligibility', 64)->index();
            $table->string('catalog_eligibility', 64)->default('eligible');
            $table->string('formal_verification_status', 32)->default('not_ratified');
            $table->timestamp('verified_at')->nullable();
            $table->json('eligibility_reasons')->nullable();
            $table->json('provenance_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('v2_material_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('v2_product_id')->constrained('v2_products')->cascadeOnDelete();
            $table->string('section_id', 64);
            $table->string('section_name', 128);
            $table->string('section_role', 64)->index();
            $table->string('contact_likelihood', 32)->index();
            $table->float('composition_total')->nullable();
            $table->string('composition_completeness', 64);
            $table->string('verification_status', 64)->index();
            $table->text('source_text')->nullable();
            $table->json('provenance')->nullable();
            $table->timestamps();
        });

        Schema::create('v2_material_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('v2_material_section_id')->constrained('v2_material_sections')->cascadeOnDelete();
            $table->string('canonical_material', 128)->index();
            $table->string('material_class', 64)->index();
            $table->float('percentage')->nullable();
            $table->string('base_fiber', 128)->nullable()->index();
            $table->string('sourcing_modifier', 64)->nullable();
            $table->string('treatment_modifier', 64)->nullable();
            $table->string('fiber_variant_modifier', 64)->nullable();
            $table->string('taxonomy_status', 64);
            $table->string('decomposition_status', 64);
            $table->text('source_text')->nullable();
            $table->json('provenance')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_material_components');
        Schema::dropIfExists('v2_material_sections');
        Schema::dropIfExists('v2_products');
    }
};
