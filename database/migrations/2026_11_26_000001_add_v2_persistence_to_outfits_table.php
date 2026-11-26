<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outfits', function (Blueprint $table) {
            $table->string('catalog_version', 8)->default('v0')->index()->after('user_id');
            $table->json('selected_v2_product_ids')->nullable()->after('selected_garment_ids');
            $table->json('v2_context')->nullable()->after('missing_data');
            $table->string('v2_fingerprint', 64)->nullable()->unique()->after('v2_context');
        });
    }

    public function down(): void
    {
        Schema::table('outfits', function (Blueprint $table) {
            $table->dropUnique(['v2_fingerprint']);
            $table->dropIndex(['catalog_version']);
            $table->dropColumn([
                'catalog_version',
                'selected_v2_product_ids',
                'v2_context',
                'v2_fingerprint',
            ]);
        });
    }
};
