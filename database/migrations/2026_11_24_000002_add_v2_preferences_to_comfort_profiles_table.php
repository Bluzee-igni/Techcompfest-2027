<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comfort_profiles', function (Blueprint $table) {
            $table->json('preferred_materials')->nullable()->after('fit_preferences');
            $table->json('avoided_materials')->nullable()->after('preferred_materials');
            $table->json('preferred_colors')->nullable()->after('avoided_materials');
            $table->decimal('max_price', 10, 2)->nullable()->after('preferred_colors');
            $table->boolean('strict_price_filter')->default(false)->after('max_price');
            $table->boolean('strict_exclude_all_layers')->default(false)->after('strict_price_filter');
        });
    }

    public function down(): void
    {
        Schema::table('comfort_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'preferred_materials',
                'avoided_materials',
                'preferred_colors',
                'max_price',
                'strict_price_filter',
                'strict_exclude_all_layers',
            ]);
        });
    }
};
