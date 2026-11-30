<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:45:36 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive, nullable columns for the hardened concrete testing process.
 * Existing columns and behaviour are left unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_qc_samples', function (Blueprint $table) {
            if (!Schema::hasColumn('mm_qc_samples', 'sample_origin')) {
                $table->string('sample_origin', 20)->nullable()->after('source_location'); // plant, site, in_situ
            }
            if (!Schema::hasColumn('mm_qc_samples', 'mix_design_id')) {
                $table->foreignId('mix_design_id')->nullable()->after('concrete_grade_id')
                    ->constrained('mm_mix_designs')->nullOnDelete();
            }
            if (!Schema::hasColumn('mm_qc_samples', 'pour_quantity_m3')) {
                $table->decimal('pour_quantity_m3', 10, 2)->nullable()->after('sample_origin');
            }
            if (!Schema::hasColumn('mm_qc_samples', 'structure_element')) {
                $table->string('structure_element', 150)->nullable()->after('pour_quantity_m3');
            }
            if (!Schema::hasColumn('mm_qc_samples', 'cast_by_personnel_id')) {
                $table->foreignId('cast_by_personnel_id')->nullable()->after('sampled_by')
                    ->constrained('mm_personnels')->nullOnDelete();
            }
        });

        Schema::table('mm_qc_test_types', function (Blueprint $table) {
            if (!Schema::hasColumn('mm_qc_test_types', 'test_family')) {
                // cube_compressive, cylinder_compressive, flexural, split_tensile, core,
                // rebound, upv, water_permeability, rcpt
                $table->string('test_family', 40)->nullable()->after('layout_type');
                $table->index('test_family');
            }
        });

        Schema::table('mm_qc_test_sets', function (Blueprint $table) {
            if (!Schema::hasColumn('mm_qc_test_sets', 'ctm_equipment_id')) {
                $table->foreignId('ctm_equipment_id')->nullable()->after('testing_date')
                    ->constrained('mm_qc_lab_equipments')->nullOnDelete();
            }
            if (!Schema::hasColumn('mm_qc_test_sets', 'ctm_calibration_ref')) {
                $table->string('ctm_calibration_ref', 150)->nullable()->after('ctm_equipment_id');
            }
            if (!Schema::hasColumn('mm_qc_test_sets', 'conformity_status')) {
                // pending, pass, fail, not_applicable
                $table->string('conformity_status', 20)->nullable()->after('status');
            }
        });

        Schema::table('mm_qc_test_specimens', function (Blueprint $table) {
            if (!Schema::hasColumn('mm_qc_test_specimens', 'specimen_code')) {
                $table->string('specimen_code', 80)->nullable()->unique()->after('identification_mark');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'lifecycle_status')) {
                // cast, demoulded, curing, in_transit, received, tested, damaged, discarded
                $table->string('lifecycle_status', 20)->nullable()->after('status');
                $table->index('lifecycle_status');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'demoulded_at')) {
                $table->dateTime('demoulded_at')->nullable()->after('lifecycle_status');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'curing_tank_id')) {
                $table->foreignId('curing_tank_id')->nullable()->after('demoulded_at')
                    ->constrained('mm_qc_lab_equipments')->nullOnDelete();
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'received_at')) {
                $table->dateTime('received_at')->nullable()->after('curing_tank_id');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'received_condition')) {
                $table->string('received_condition', 50)->nullable()->after('received_at');
            }
            foreach (['measured_length_mm', 'measured_width_mm', 'measured_height_mm'] as $column) {
                if (!Schema::hasColumn('mm_qc_test_specimens', $column)) {
                    $table->decimal($column, 8, 2)->nullable()->after('cross_sectional_area');
                }
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'failure_pattern')) {
                $table->string('failure_pattern', 50)->nullable()->after('failure_type');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'photo_path')) {
                $table->string('photo_path')->nullable()->after('failure_pattern');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'tested_by')) {
                $table->foreignId('tested_by')->nullable()->after('photo_path')
                    ->constrained('mm_users')->nullOnDelete();
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'tested_at')) {
                $table->dateTime('tested_at')->nullable()->after('tested_by');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'excluded_from_result')) {
                $table->boolean('excluded_from_result')->default(false)->after('tested_at');
            }
            if (!Schema::hasColumn('mm_qc_test_specimens', 'exclusion_reason')) {
                $table->string('exclusion_reason', 255)->nullable()->after('excluded_from_result');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mm_qc_test_specimens', function (Blueprint $table) {
            foreach (['tested_by', 'curing_tank_id'] as $fk) {
                if (Schema::hasColumn('mm_qc_test_specimens', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            if (Schema::hasColumn('mm_qc_test_specimens', 'specimen_code')) {
                $table->dropUnique(['specimen_code']);
            }
            if (Schema::hasColumn('mm_qc_test_specimens', 'lifecycle_status')) {
                $table->dropIndex(['lifecycle_status']);
            }
            foreach ([
                'specimen_code', 'lifecycle_status', 'demoulded_at', 'received_at', 'received_condition',
                'measured_length_mm', 'measured_width_mm', 'measured_height_mm', 'failure_pattern',
                'photo_path', 'tested_at', 'excluded_from_result', 'exclusion_reason',
            ] as $column) {
                if (Schema::hasColumn('mm_qc_test_specimens', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('mm_qc_test_sets', function (Blueprint $table) {
            if (Schema::hasColumn('mm_qc_test_sets', 'ctm_equipment_id')) {
                $table->dropConstrainedForeignId('ctm_equipment_id');
            }
            foreach (['ctm_calibration_ref', 'conformity_status'] as $column) {
                if (Schema::hasColumn('mm_qc_test_sets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('mm_qc_test_types', function (Blueprint $table) {
            if (Schema::hasColumn('mm_qc_test_types', 'test_family')) {
                $table->dropIndex(['test_family']);
                $table->dropColumn('test_family');
            }
        });

        Schema::table('mm_qc_samples', function (Blueprint $table) {
            foreach (['cast_by_personnel_id', 'mix_design_id'] as $fk) {
                if (Schema::hasColumn('mm_qc_samples', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            foreach (['sample_origin', 'pour_quantity_m3', 'structure_element'] as $column) {
                if (Schema::hasColumn('mm_qc_samples', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
