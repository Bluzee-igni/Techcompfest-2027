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
        Schema::table('comfort_profiles', function (Blueprint $table) {
            $table->string('default_region_code', 32)->nullable()->after('notes');
            $table->index('default_region_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comfort_profiles', function (Blueprint $table) {
            $table->dropIndex(['default_region_code']);
            $table->dropColumn('default_region_code');
        });
    }
};
