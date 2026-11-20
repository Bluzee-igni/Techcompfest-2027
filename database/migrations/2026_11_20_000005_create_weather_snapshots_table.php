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
        Schema::create('weather_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('region_code');
            $table->foreign('region_code')->references('adm4_code')->on('regions')->cascadeOnDelete();
            $table->float('temperature');
            $table->unsignedSmallInteger('humidity');
            $table->string('weather_desc');
            $table->float('wind_speed')->nullable();
            $table->dateTime('analysis_date')->nullable();
            $table->dateTime('forecast_time');
            $table->dateTime('fetched_at')->index();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['region_code', 'fetched_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('weather_snapshots');
    }
};
