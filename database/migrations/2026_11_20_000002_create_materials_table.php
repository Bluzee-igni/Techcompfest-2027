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
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('composition')->nullable();
            $table->string('texture')->nullable();
            $table->string('weight_class')->nullable();
            $table->string('breathability_note')->nullable();
            $table->text('care_notes')->nullable();
            $table->text('source_conflict_note')->nullable();
            $table->string('source_url')->nullable();
            $table->date('source_checked_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
