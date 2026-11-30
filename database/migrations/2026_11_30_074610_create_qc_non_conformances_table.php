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
        if (!Schema::hasTable('mm_qc_non_conformances')) {
            Schema::create('mm_qc_non_conformances', function (Blueprint $table) {
                $table->engine('InnoDB');
                $table->id();
                $table->foreignId('plant_id')->constrained('mm_plants')->cascadeOnDelete();
                $table->string('ncr_no', 50);
                // test_set, conformity_group, specimen_variation, overdue, manual
                $table->string('source_type', 30);
                $table->foreignId('qc_test_id')->nullable()->constrained('mm_qc_tests')->nullOnDelete();
                $table->foreignId('qc_test_set_id')->nullable()->constrained('mm_qc_test_sets')->nullOnDelete();
                $table->foreignId('conformity_group_id')->nullable()->constrained('mm_qc_conformity_groups')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('mm_patrons')->nullOnDelete();
                $table->foreignId('dispatch_id')->nullable()->constrained('mm_dispatches')->nullOnDelete();
                $table->foreignId('concrete_grade_id')->nullable()->constrained('mm_concrete_grades')->nullOnDelete();
                $table->string('severity', 20)->default('major'); // minor, major, critical
                $table->text('description')->nullable();
                $table->text('root_cause')->nullable();
                $table->text('corrective_action')->nullable();
                $table->text('preventive_action')->nullable();
                // none, core, rebound, upv, load_test
                $table->string('investigation_method', 20)->nullable();
                // accepted, accepted_with_concession, rejected, remove_and_replace
                $table->string('decision', 30)->nullable();
                $table->string('status', 20)->default('open'); // open, investigating, closed
                $table->foreignId('raised_by')->nullable()->constrained('mm_users')->nullOnDelete();
                $table->foreignId('closed_by')->nullable()->constrained('mm_users')->nullOnDelete();
                $table->dateTime('closed_at')->nullable();
                $table->text('closure_remarks')->nullable();
                $table->auditColumns();

                $table->unique(['plant_id', 'ncr_no'], 'qc_ncr_plant_no_unique');
                $table->index(['plant_id', 'status'], 'qc_ncr_plant_status_idx');
                $table->index(['source_type', 'qc_test_set_id'], 'qc_ncr_source_set_idx');
            });
        }

        // Investigation samples (core / rebound / UPV) link back to the NCR that requested them.
        Schema::table('mm_qc_samples', function (Blueprint $table) {
            if (!Schema::hasColumn('mm_qc_samples', 'non_conformance_id')) {
                $table->foreignId('non_conformance_id')->nullable()->after('dispatch_id')
                    ->constrained('mm_qc_non_conformances')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('mm_qc_samples', function (Blueprint $table) {
            if (Schema::hasColumn('mm_qc_samples', 'non_conformance_id')) {
                $table->dropConstrainedForeignId('non_conformance_id');
            }
        });

        Schema::dropIfExists('mm_qc_non_conformances');
    }
};
