<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:45:37 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mm_qc_grade_statistics')) {
            return;
        }

        // Snapshots of rolling mean / standard deviation per plant, grade and age.
        Schema::create('mm_qc_grade_statistics', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->foreignId('plant_id')->constrained('mm_plants')->cascadeOnDelete();
            $table->foreignId('concrete_grade_id')->constrained('mm_concrete_grades')->cascadeOnDelete();
            $table->unsignedSmallInteger('age_days')->default(28);
            $table->unsignedInteger('result_count');
            $table->decimal('mean_mpa', 8, 2)->nullable();
            $table->decimal('sd_mpa', 8, 3)->nullable();
            $table->string('sd_source', 20)->default('assumed'); // assumed, established
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->dateTime('computed_at');
            $table->timestamps();

            $table->index(['plant_id', 'concrete_grade_id', 'age_days', 'computed_at'], 'qc_grade_stat_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_qc_grade_statistics');
    }
};
