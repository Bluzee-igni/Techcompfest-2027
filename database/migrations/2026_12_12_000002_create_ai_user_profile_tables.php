<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 5.4 snapshot persistence: one AI profile per user, normalized
 * inferred-preference rows, and an append-only revision log. Explicit
 * preferences remain solely in comfort_profiles (untouched by this migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->string('inference_algorithm_version', 64)->nullable();
            $table->timestamp('last_inference_at')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->string('last_batch_id', 128)->nullable();
            $table->timestamps();
        });

        Schema::create('ai_inferred_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_user_profile_id')->constrained()->cascadeOnDelete();
            $table->string('attribute_type', 64);
            $table->string('attribute_value', 128);
            $table->string('weather_bucket', 16);
            $table->string('activity_bucket', 64)->default('any');
            $table->string('direction', 16);
            $table->string('confidence_tier', 16);
            $table->unsignedInteger('positive_count');
            $table->unsignedInteger('negative_count');
            $table->unsignedInteger('consecutive_negative_count');
            $table->double('positive_ratio');
            $table->double('negative_ratio');
            $table->unsignedInteger('total_evidence');
            $table->string('source', 32)->default('interaction-derived');
            $table->string('status', 32);
            $table->string('algorithm_version', 64);
            $table->string('taxonomy_version', 32);
            $table->string('batch_id', 128);
            $table->timestamp('last_evidence_at');
            $table->timestamp('status_since');
            $table->timestamps();

            $table->unique(
                ['ai_user_profile_id', 'attribute_type', 'attribute_value', 'weather_bucket', 'activity_bucket'],
                'ai_inf_bucket_unique',
            );
            $table->index(['ai_user_profile_id', 'status'], 'ai_inf_profile_status_idx');
        });

        Schema::create('ai_profile_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_user_profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->string('batch_id', 128);
            $table->string('algorithm_version', 64);
            $table->string('action', 32);
            $table->json('summary')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['ai_user_profile_id', 'batch_id'], 'ai_rev_profile_batch_unique');
            $table->index(['ai_user_profile_id', 'revision'], 'ai_rev_profile_revision_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_profile_revisions');
        Schema::dropIfExists('ai_inferred_preferences');
        Schema::dropIfExists('ai_user_profiles');
    }
};
