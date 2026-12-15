<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('catalog_version', 8)->default('v2');
            $table->string('interaction_type', 24);
            $table->foreignId('outfit_id')->nullable()->constrained('outfits')->nullOnDelete();
            $table->string('item_identifier', 128);
            $table->string('replacement_item_identifier', 128)->nullable();
            $table->string('outfit_type', 32)->nullable();
            $table->json('context_snapshot')->nullable();
            $table->json('attribute_snapshot')->nullable();
            $table->json('replacement_attribute_snapshot')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'interaction_type', 'created_at'], 'rec_inter_user_type_created_idx');
            $table->index(['user_id', 'item_identifier'], 'rec_inter_user_item_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_interactions');
    }
};
