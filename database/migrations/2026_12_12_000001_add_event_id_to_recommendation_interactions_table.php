<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recommendation_interactions', function (Blueprint $table) {
            // Client-generated UUID identifying one logical user action (Stage 4 D-1).
            // Nullable for backward compatibility: legacy rows and requests
            // without event_id keep working and are simply not deduplicated.
            $table->uuid('event_id')->nullable()->after('id');
            $table->unique(['user_id', 'event_id'], 'rec_inter_user_event_unique');
        });
    }

    public function down(): void
    {
        Schema::table('recommendation_interactions', function (Blueprint $table) {
            $table->dropUnique('rec_inter_user_event_unique');
            $table->dropColumn('event_id');
        });
    }
};
