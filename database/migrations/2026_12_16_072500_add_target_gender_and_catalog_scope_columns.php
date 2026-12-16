<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('v2_products', function (Blueprint $table): void {
            $table->string('target_gender', 16)->default('women')->index()->after('category');
        });

        Schema::table('comfort_profiles', function (Blueprint $table): void {
            $table->string('catalog_scope', 16)->default('all')->after('default_region_code');
        });
    }

    public function down(): void
    {
        Schema::table('v2_products', function (Blueprint $table): void {
            $table->dropIndex(['target_gender']);
            $table->dropColumn('target_gender');
        });

        Schema::table('comfort_profiles', function (Blueprint $table): void {
            $table->dropColumn('catalog_scope');
        });
    }
};
