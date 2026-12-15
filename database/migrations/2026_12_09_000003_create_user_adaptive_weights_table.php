<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_adaptive_weights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('attribute_type', 32);
            $table->string('attribute_value', 128);
            $table->decimal('weight', 5, 2)->default(0.00);
            $table->unsignedInteger('positive_count')->default(0);
            $table->unsignedInteger('negative_count')->default(0);
            $table->unsignedInteger('consecutive_negative_count')->default(0);
            $table->timestamp('last_interacted_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'attribute_type', 'attribute_value'], 'user_adapt_weights_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_adaptive_weights');
    }
};
