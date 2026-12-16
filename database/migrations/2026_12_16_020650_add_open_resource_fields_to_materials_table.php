<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->string('image_url', 1024)->nullable()->after('care_notes');
            $table->string('image_attribution', 255)->nullable()->after('image_url');
            $table->text('description')->nullable()->after('image_attribution');
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropColumn(['image_url', 'image_attribution', 'description']);
        });
    }
};
