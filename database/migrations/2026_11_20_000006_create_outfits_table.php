<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('outfits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('region_code')->nullable();
            $table->string('activity');
            $table->json('selected_garment_ids');
            $table->foreignId('weather_snapshot_id')->nullable()->constrained('weather_snapshots')->nullOnDelete();
            $table->json('recommendation_reasons');
            $table->json('missing_data');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outfits');
    }
};
