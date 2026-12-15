<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comfort_profiles', function (Blueprint $table) {
            $table->json('avoided_fits')->nullable()->after('fit_preferences');
            $table->string('breathability_preference', 32)->nullable()->after('avoided_fits');
        });
    }

    public function down(): void
    {
        Schema::table('comfort_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'avoided_fits',
                'breathability_preference',
            ]);
        });
    }
};
