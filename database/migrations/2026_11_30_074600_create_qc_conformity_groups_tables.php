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
        // IS 456 Table 11 conformity: non-overlapping groups of consecutive sample results.
        if (!Schema::hasTable('mm_qc_conformity_groups')) {
            Schema::create('mm_qc_conformity_groups', function (Blueprint $table) {
                $table->engine('InnoDB');
                $table->id();
                $table->foreignId('plant_id')->constrained('mm_plants')->cascadeOnDelete();
                $table->foreignId('concrete_grade_id')->constrained('mm_concrete_grades')->cascadeOnDelete();
                $table->unsignedSmallInteger('age_days')->default(28);
                $table->unsignedInteger('group_no');
                $table->decimal('fck_mpa', 6, 2);
                $table->decimal('sd_used_mpa', 8, 3)->nullable();
                $table->string('sd_source', 20)->nullable(); // assumed, established
                $table->decimal('required_mean_mpa', 8, 2)->nullable();
                $table->decimal('required_min_individual_mpa', 8, 2)->nullable();
                $table->decimal('actual_mean_mpa', 8, 2)->nullable();
                $table->decimal('actual_min_individual_mpa', 8, 2)->nullable();
                $table->string('status', 20)->default('open'); // open, pass, fail
                $table->json('criteria_snapshot')->nullable();
                $table->dateTime('evaluated_at')->nullable();
                $table->auditColumns();

                $table->unique(['plant_id', 'concrete_grade_id', 'age_days', 'group_no'], 'qc_conf_group_unique');
                $table->index(['plant_id', 'status'], 'qc_conf_group_plant_status_idx');
            });
        }

        if (!Schema::hasTable('mm_qc_conformity_group_items')) {
            Schema::create('mm_qc_conformity_group_items', function (Blueprint $table) {
                $table->engine('InnoDB');
                $table->id();
                $table->foreignId('conformity_group_id')->constrained('mm_qc_conformity_groups')->cascadeOnDelete();
                $table->foreignId('qc_test_set_id')->constrained('mm_qc_test_sets')->cascadeOnDelete();
                $table->unsignedTinyInteger('sequence_no');
                $table->decimal('sample_strength_mpa', 8, 2);
                $table->boolean('individual_ok')->nullable();
                $table->timestamps();

                $table->unique('qc_test_set_id', 'qc_conf_item_set_unique');
                $table->unique(['conformity_group_id', 'sequence_no'], 'qc_conf_item_group_seq_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_qc_conformity_group_items');
        Schema::dropIfExists('mm_qc_conformity_groups');
    }
};
